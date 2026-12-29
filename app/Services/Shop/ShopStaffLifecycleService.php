<?php

namespace App\Services\Shop;

use App\Models\GlobalRole;
use App\Models\Profile;
use App\Models\ShopRoleTemplate;
use App\Models\ShopStaffProfile;
use App\Models\UserShopRole;
use App\Services\Authz;
use Illuminate\Support\Facades\Hash;

/**
 * Faithful port of the `manage-shop-staff` edge function ("Phase B1 -
 * Shop staff lifecycle management"): suspend / reactivate / terminate /
 * reset_password / update_profile / update_role. Caller must be Shop
 * Admin for the target shop or super_admin; never touches a super_admin
 * target; destructive actions can't target the caller's own account.
 */
class ShopStaffLifecycleService
{
    private const SHOP_ROLES = ['shop_admin', 'manager', 'cashier', 'sales_staff', 'inventory_staff', 'accountant', 'technician'];
    private const DESTRUCTIVE = ['suspend', 'terminate', 'reset_password', 'update_role'];

    /** @return array{0:int,1:array} [status, body] */
    public function manage(?string $callerId, string $shopId, string $userId, string $action, array $payload): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        if ($shopId === '' || $userId === '' || $action === '') {
            return [400, ['error' => 'shop_id, user_id and action are required']];
        }

        $isSuper = Authz::isSuperAdmin($callerId);
        if (! $isSuper && ! Authz::hasShopRole($callerId, $shopId, ['shop_admin'])) {
            return [403, ['error' => 'Forbidden: Shop Admin required']];
        }

        if (GlobalRole::where('user_id', $userId)->where('role', 'super_admin')->exists()) {
            return [403, ['error' => 'Cannot modify a Super Admin']];
        }

        $membership = UserShopRole::where('shop_id', $shopId)->where('user_id', $userId)->first();
        if (! $membership) {
            return [404, ['error' => 'Staff member not found in this shop']];
        }

        if (in_array($action, self::DESTRUCTIVE, true) && $userId === $callerId) {
            return [403, ['error' => 'Cannot perform this action on yourself']];
        }

        try {
            if ($action === 'suspend') {
                $membership->update(['status' => 'suspended']);
                ShopStaffProfile::where('shop_id', $shopId)->where('user_id', $userId)->update(['status' => 'suspended']);

                return [200, ['ok' => true]];
            }

            if ($action === 'reactivate') {
                $membership->update(['status' => 'active']);
                ShopStaffProfile::where('shop_id', $shopId)->where('user_id', $userId)
                    ->update(['status' => 'active', 'termination_date' => null]);

                return [200, ['ok' => true]];
            }

            if ($action === 'terminate') {
                $membership->update(['status' => 'terminated']);
                ShopStaffProfile::updateOrCreate(
                    ['shop_id' => $shopId, 'user_id' => $userId],
                    ['status' => 'terminated', 'termination_date' => now()->toDateString()]
                );

                return [200, ['ok' => true]];
            }

            if ($action === 'reset_password') {
                $newPwd = $this->generatePassword();
                $user = \App\Models\User::find($userId);
                if (! $user) {
                    return [404, ['error' => 'User not found']];
                }
                $user->password = Hash::make($newPwd);
                $user->save();
                Profile::where('user_id', $userId)->update(['must_change_password' => true]);

                return [200, ['ok' => true, 'temp_password' => $newPwd]];
            }

            if ($action === 'update_role') {
                $newRole = (string) ($payload['role'] ?? '');
                $templateId = ! empty($payload['template_id']) ? (string) $payload['template_id'] : null;
                if (! in_array($newRole, self::SHOP_ROLES, true)) {
                    return [400, ['error' => 'Invalid shop role']];
                }
                if ($templateId) {
                    $tpl = ShopRoleTemplate::find($templateId);
                    if (! $tpl || (string) $tpl->shop_id !== $shopId) {
                        return [400, ['error' => 'Role template does not belong to this shop']];
                    }
                }
                $membership->update(['role' => $newRole, 'template_id' => $templateId]);

                return [200, ['ok' => true]];
            }

            if ($action === 'update_profile') {
                $patch = [];
                foreach (['employee_code', 'department', 'designation', 'join_date', 'notes'] as $k) {
                    if (array_key_exists($k, $payload)) {
                        $patch[$k] = $payload[$k] ?: null;
                    }
                }
                ShopStaffProfile::updateOrCreate(['shop_id' => $shopId, 'user_id' => $userId], $patch);

                return [200, ['ok' => true]];
            }

            return [400, ['error' => 'Unknown action']];
        } catch (\Throwable $e) {
            return [400, ['error' => $e->getMessage()]];
        }
    }

    /** Mirrors genPassword() in the edge function (same charset/shape). */
    private function generatePassword(int $length = 12): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%^&*';
        $pool = $upper.$lower.$digits.$symbols;

        $pick = fn (string $set) => $set[random_int(0, strlen($set) - 1)];

        $out = [$pick($upper), $pick($lower), $pick($digits), $pick($symbols)];
        while (count($out) < $length) {
            $out[] = $pick($pool);
        }
        for ($i = count($out) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$out[$i], $out[$j]] = [$out[$j], $out[$i]];
        }

        return implode('', $out);
    }
}
