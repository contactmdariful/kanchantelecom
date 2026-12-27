<?php

namespace App\Services;

use App\Models\GlobalRole;
use App\Models\Shop;
use App\Models\UserActiveShop;
use App\Models\UserPermission;
use App\Models\UserShopRole;
use Illuminate\Support\Facades\Cache;

/**
 * Faithful Laravel port of the Postgres authorization functions that used
 * to back Supabase RLS on this project:
 *
 *   is_super_admin(uid)              -> Authz::isSuperAdmin($uid)
 *   has_role(uid, role)               -> Authz::hasRole($uid, $role)
 *   has_shop_role(uid, shop, roles[]) -> Authz::hasShopRole($uid, $shop, $roles)
 *   is_shop_member(uid, shop)         -> Authz::isShopMember($uid, $shop)
 *   has_permission(uid, shop, key)    -> Authz::hasPermission($uid, $shop, $key)
 *   current_shop_id()                 -> Authz::currentShopId($uid)
 *
 * Every method mirrors the exact SQL logic of its Postgres counterpart
 * (see docs/schema-conversion-notes.md for the original definitions, pulled
 * live from the Supabase project before this port). Per-table, per-action
 * write policies (e.g. "only shop_admin/manager may delete a sale") are
 * intentionally NOT generalized here -- those varied table by table in the
 * original 239 RLS policies and are ported as Laravel Policy classes
 * per-model in Phase 3, alongside the business logic that enforces them.
 * This service only carries the universal, table-independent primitives.
 */
class Authz
{
    /**
     * Mirror of ORG_ROLES in the original `sign-in-with-identifier` edge
     * function (and src/lib/permissions.ts) - global_roles values that
     * mark an account as an Organization-portal identity rather than a
     * shop-portal one. Kept in lockstep manually, same as the original.
     */
    public const ORG_ROLES = [
        'super_admin',
        'organization_manager',
        'accounts_manager',
        'inventory_manager',
        'auditor',
        'support',
    ];

    public static function isSuperAdmin(?string $uid): bool
    {
        if (! $uid) {
            return false;
        }

        return GlobalRole::where('user_id', $uid)->where('role', 'super_admin')->exists();
    }

    public static function hasRole(?string $uid, string $role): bool
    {
        if (! $uid) {
            return false;
        }

        if (GlobalRole::where('user_id', $uid)->where('role', $role)->exists()) {
            return true;
        }

        return UserShopRole::where('user_id', $uid)
            ->where('role', $role)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * @param  string[]  $roles
     */
    public static function hasShopRole(?string $uid, ?string $shopId, array $roles): bool
    {
        if (! $uid || ! $shopId) {
            return false;
        }

        if (self::isOwnerInsideShop($uid, $shopId)) {
            return true;
        }

        return UserShopRole::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->whereIn('role', $roles)
            ->exists();
    }

    public static function isShopMember(?string $uid, ?string $shopId): bool
    {
        if (! $uid || ! $shopId) {
            return false;
        }

        if (self::isOwnerInsideShop($uid, $shopId)) {
            return true;
        }

        return UserShopRole::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Port of has_any_role(_uid uuid): super admin, or any active role
     * (whatever it is) in the given/active shop. Used by RPCs that only
     * gate on "is this an authenticated, recognized shop member" rather
     * than a specific role list.
     */
    public static function hasAnyRole(?string $uid, ?string $shopId): bool
    {
        return self::isSuperAdmin($uid) || self::isShopMember($uid, $shopId);
    }

    public static function hasPermission(?string $uid, ?string $shopId, string $key): bool
    {
        if (! $uid || ! $shopId) {
            return false;
        }

        if (self::isSuperAdmin($uid)) {
            return true;
        }

        return UserPermission::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('permission_key', $key)
            ->where('granted', true)
            ->exists();
    }

    /**
     * Resolve the user's current active shop, exactly like the Postgres
     * current_shop_id() function: the shop stored in user_active_shop for
     * this user, but only if they are still a member of it (or are a
     * super admin). Returns null if there is no valid active shop, which
     * callers (ShopScope) must treat as "no shop context" rather than
     * "all shops".
     */
    public static function currentShopId(?string $uid): ?string
    {
        if (! $uid) {
            return null;
        }

        if (($requested = self::requestedShop($uid)) !== null) {
            return $requested;
        }

        $row = UserActiveShop::where('user_id', $uid)->first();
        if (! $row) {
            return null;
        }

        if (self::isShopMember($uid, $row->shop_id) || self::isSuperAdmin($uid)) {
            return $row->shop_id;
        }

        return null;
    }

    /**
     * A super admin who has opened a shop acts there as that shop's admin.
     * Uses only the header so that the membership checks can call it.
     */
    private static function isOwnerInsideShop(string $uid, string $shopId): bool
    {
        if (! app()->bound('request') || (string) request()->header('X-Shop-Id', '') !== $shopId) {
            return false;
        }

        return $uid === (\Illuminate\Support\Facades\Auth::id() ?? auth('sanctum')->id()) && self::isSuperAdmin($uid);
    }

    /**
     * The shop this request was made from (X-Shop-Id, sent by the shop
     * portal). It keeps every browser tab on its own shop - so a second tab
     * switching shops cannot redirect writes - and confines a super admin who
     * is working inside one shop to that shop's rows.
     */
    public static function requestedShop(?string $uid): ?string
    {
        if (! $uid || ! app()->bound('request')) {
            return null;
        }

        $request = request();
        $id = (string) $request->header('X-Shop-Id', '');

        if ($id === '' || $uid !== (\Illuminate\Support\Facades\Auth::id() ?? auth('sanctum')->id())) {
            return null;
        }

        $key = "shop_context.{$uid}.{$id}";

        if (! $request->attributes->has($key)) {
            $allowed = self::isShopMember($uid, $id) || (self::isSuperAdmin($uid) && Shop::whereKey($id)->exists());
            $request->attributes->set($key, $allowed);
        }

        if (! $request->attributes->get($key)) {
            // Access to the selected shop was removed: behave as before (no
            // shop) so the user can still pick another one.
            if (UserActiveShop::where('user_id', $uid)->value('shop_id') === $id) {
                return null;
            }
            abort(403, 'You do not have access to this shop.');
        }

        return $id;
    }

    /**
     * Laravel equivalent of the set_active_shop(_shop uuid) RPC. Validates
     * the shop exists, is active, and the user may access it, then upserts
     * user_active_shop. Throws \RuntimeException with a message safe to
     * surface to the API layer (controller maps these to 4xx responses).
     */
    public static function setActiveShop(string $uid, string $shopId): Shop
    {
        $shop = Shop::find($shopId);

        if (! $shop) {
            throw new \RuntimeException('Shop not found');
        }

        if ($shop->status !== 'active') {
            throw new \RuntimeException('Shop is not active');
        }

        if (! self::isSuperAdmin($uid) && ! self::isShopMember($uid, $shopId)) {
            throw new \RuntimeException('Access denied to this shop');
        }

        UserActiveShop::updateOrCreate(
            ['user_id' => $uid],
            ['shop_id' => $shopId, 'updated_at' => now()],
        );

        return $shop;
    }

    /**
     * Port of assert_active_shop(): the current user's active shop, or an
     * exception if there isn't one. Services that used to rely on Postgres
     * current_shop_id() being set call this first.
     */
    public static function assertActiveShop(?string $uid): string
    {
        $shopId = self::currentShopId($uid);

        if ($shopId === null) {
            throw new \RuntimeException('No active shop context. Please select a shop first.');
        }

        return $shopId;
    }

    /**
     * Port of can_complete_pos_sale(_user_id uuid): super admin, OR a
     * shop_admin/manager/cashier/sales_staff whose 'pos' permission has not
     * been explicitly revoked, OR anyone explicitly granted 'pos'.
     */
    public static function canCompletePosSale(?string $uid): bool
    {
        if (! $uid) {
            return false;
        }

        if (self::isSuperAdmin($uid)) {
            return true;
        }

        $shopId = self::currentShopId($uid);
        if ($shopId === null) {
            return false;
        }

        $hasRoleAccess = UserShopRole::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->whereIn('role', ['shop_admin', 'manager', 'cashier', 'sales_staff'])
            ->exists();

        if ($hasRoleAccess) {
            $explicitlyRevoked = UserPermission::where('user_id', $uid)
                ->where('shop_id', $shopId)
                ->where('permission_key', 'pos')
                ->where('granted', false)
                ->exists();

            if (! $explicitlyRevoked) {
                return true;
            }
        }

        return UserPermission::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('permission_key', 'pos')
            ->where('granted', true)
            ->exists();
    }

    /**
     * Port of is_admin_or_super(_uid uuid): super admin, OR an active
     * shop_admin in the user's current shop. Used to gate destructive
     * operations like cancel_sale.
     */
    public static function isAdminOrSuper(?string $uid): bool
    {
        if (! $uid) {
            return false;
        }

        if (self::isSuperAdmin($uid)) {
            return true;
        }

        $shopId = self::currentShopId($uid);
        if ($shopId === null) {
            return false;
        }

        return UserShopRole::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->where('role', 'shop_admin')
            ->exists();
    }

    /**
     * Port of is_manager(_uid uuid): super admin, OR an active
     * shop_admin/manager in the user's current shop. Used to gate
     * sale-editing and due-collection-account-change operations.
     */
    public static function isManager(?string $uid): bool
    {
        if (! $uid) {
            return false;
        }

        if (self::isSuperAdmin($uid)) {
            return true;
        }

        $shopId = self::currentShopId($uid);
        if ($shopId === null) {
            return false;
        }

        return UserShopRole::where('user_id', $uid)
            ->where('shop_id', $shopId)
            ->where('status', 'active')
            ->whereIn('role', ['shop_admin', 'manager'])
            ->exists();
    }
}
