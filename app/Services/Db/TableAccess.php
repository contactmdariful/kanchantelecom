<?php

namespace App\Services\Db;

use App\Services\Authz;
use App\Models\UserShopRole;
use Illuminate\Database\Eloquent\Builder;

/**
 * Port of the Postgres row-level-security policies for the generic
 * /api/db/query endpoint. ShopScope only isolates shops; it says nothing
 * about WHO may read or write a table. Without this class any logged-in
 * user could edit global_roles, users, etc.
 *
 * Anything not listed here (including every table without an Eloquent
 * model, e.g. users / personal_access_tokens) is denied.
 */
class TableAccess
{
    private const A = ['shop_admin'];
    private const AM = ['shop_admin', 'manager'];
    private const AMI = ['shop_admin', 'manager', 'inventory_manager'];
    private const IMG = ['shop_admin', 'manager', 'inventory_staff'];
    private const M = '*';        // any active member of the current shop
    private const S = 'super';    // super admin only
    private const X = null;       // never writable from the client

    /** table => [insert, update, delete] */
    private const WRITE = [
        'accounts' => [self::M, self::M, self::AM],
        'accounts_reset_snapshots' => [self::M, self::AM, self::AM],
        'audit_logs' => [self::M, self::AM, self::AM],
        'brands' => [self::M, self::M, self::AM],
        'categories' => [self::M, self::M, self::AM],
        'customer_groups' => [self::AM, self::AM, self::AM],
        'customers' => [self::M, self::AM, self::A],
        'daily_closings' => [self::M, self::M, self::AM],
        'damaged_items' => [self::M, self::M, self::AM],
        'due_collections' => [self::M, self::M, self::AM],
        'dues' => [self::M, self::M, self::AM],
        'expenses' => [self::M, self::M, self::AM],
        'export_history' => [self::M, self::AM, self::AM],
        'goods_receipts' => [self::A, self::A, self::A],
        'installment_payments' => [self::M, self::M, self::AM],
        'installments' => [self::M, self::M, self::AM],
        'inventory_adjustments' => [self::A, self::A, self::A],
        'inventory_batches' => [self::IMG, self::IMG, self::X],
        'inventory_movements' => [['shop_admin', 'manager', 'inventory_manager', 'inventory_staff'], self::AMI, self::A],
        'inventory_serials' => [self::IMG, self::IMG, self::X],
        'mobile_banking_services' => [self::M, self::M, self::AM],
        'opening_stock' => [self::A, self::A, self::A],
        'personal_ledger_people' => [self::M, self::M, self::AM],
        'personal_ledger_transactions' => [self::M, self::M, self::AM],
        'print_templates' => [self::M, self::AM, self::AM],
        'product_images' => [self::IMG, self::IMG, self::IMG],
        'product_variants' => [self::M, self::M, self::AM],
        'products' => [self::M, self::AM, self::AM],
        'purchase_drafts' => [self::M, self::M, self::AM],
        'purchase_items' => [self::M, self::M, self::AM],
        'purchase_orders' => [self::A, self::A, self::A],
        'purchase_returns' => [self::A, self::A, self::A],
        'purchases' => [self::M, self::M, self::AM],
        'reconciliations' => [self::M, self::M, self::AM],
        'returns' => [self::M, self::M, self::AM],
        'sale_items' => [self::M, self::M, self::AM],
        'sales' => [self::M, self::AM, self::AM],
        'shop_role_templates' => [self::A, self::A, self::A],
        'shop_settings' => [self::A, self::A, self::X],
        'shop_staff_profiles' => [self::A, self::A, self::A],
        // Which messages go out costs the owner money, so only the owner changes it.
        'sms_automation_rules' => [self::S, self::S, self::S],
        'sms_logs' => [self::M, self::AM, self::AM],
        'sms_settings' => [self::S, self::S, self::S],
        'sms_templates' => [self::S, self::S, self::S],
        'stock_items' => [self::M, self::M, self::AM],
        'stock_movements' => [self::M, self::M, self::AM],
        'store_settings' => [self::AM, self::AM, self::AM],
        'supplier_categories' => [self::AM, self::AM, self::AM],
        'supplier_payments' => [self::M, self::M, self::AM],
        'supplier_purchase_balances' => [self::A, self::A, self::A],
        'suppliers' => [self::AMI, self::AM, self::AM],
        'transactions' => [self::M, self::M, self::AM],
        'units_of_measure' => [self::A, self::A, self::X],
        'user_permissions' => [self::A, self::A, self::A],
        'user_shop_roles' => [self::A, self::A, self::A],
        'variant_groups' => [self::M, self::M, self::AM],
        'warranty_claims' => [self::X, self::X, self::AM], // written by WarrantyService
        'global_roles' => [self::S, self::S, self::S],
        'shops' => [self::S, self::A, self::S],
        'welcome_emails' => [self::S, self::S, self::S],
        'shop_impersonation_sessions' => [self::S, self::S, self::S],
        'shop_impersonation_tokens' => [self::S, self::S, self::S],
        // ownership-based, see writeConstraint()
        'profiles' => [self::M, self::M, self::X],
        'user_active_shop' => [self::M, self::M, self::M],
        'ui_events' => [self::M, self::X, self::X],
    ];

    /** Readable but never writable from the client. */
    private const READ_ONLY = [
        'v_inventory_current_stock', 'v_batch_expiry_status',
        'access_denial_logs', 'rpc_error_logs', 'inventory_drift_alerts', 'inventory_ledger',
        'sale_item_stock_allocations', 'pur_number_counters', 'product_code_counters',
    ];

    /** child table (no shop_id) => [foreign key, parent table] */
    private const CHILD = [
        'return_items' => ['return_id', 'returns'],
        'purchase_order_items' => ['po_id', 'purchase_orders'],
        'goods_receipt_items' => ['grn_id', 'goods_receipts'],
        'goods_receipt_serials' => ['grn_item_id', 'goods_receipt_items'],
        'landed_costs' => ['grn_id', 'goods_receipts'],
        'purchase_return_items' => ['return_id', 'purchase_returns'],
        'purchase_return_replacements' => ['return_id', 'purchase_returns'],
    ];

    private const OPS = ['insert' => 0, 'update' => 1, 'delete' => 2];

    public static function uid(): ?string
    {
        return auth()->id();
    }

    public static function isSuper(): bool
    {
        return Authz::isSuperAdmin(self::uid());
    }

    public static function shopId(): ?string
    {
        return Authz::currentShopId(self::uid());
    }

    public static function known(string $table): bool
    {
        return TableModelMap::modelFor($table) !== null
            && (isset(self::WRITE[$table]) || isset(self::CHILD[$table]) || in_array($table, self::READ_ONLY, true));
    }

    public static function isShopTable(string $table): bool
    {
        $class = TableModelMap::modelFor($table);

        return $class && in_array(\App\Models\Concerns\BelongsToShop::class, class_uses_recursive($class), true);
    }

    private static function shopsWhereAdmin(): array
    {
        return UserShopRole::withoutGlobalScopes()->where('user_id', self::uid())
            ->where('status', 'active')->where('role', 'shop_admin')->pluck('shop_id')->all();
    }

    private static function memberShops(): array
    {
        return UserShopRole::withoutGlobalScopes()->where('user_id', self::uid())
            ->where('status', 'active')->pluck('shop_id')->all();
    }

    /** Narrow a select/update/delete query to the rows this user may see. */
    public static function scopeRead(string $table, Builder $query): Builder
    {
        $uid = self::uid();

        if (isset(self::CHILD[$table])) {
            [$fk, $parent] = self::CHILD[$table];
            $parentModel = TableModelMap::newInstance($parent);
            $query->whereIn($fk, self::scopeRead($parent, $parentModel->newQuery())->select($parentModel->getKeyName()));

            return $query;
        }

        if ($table === 'units_of_measure' && ! self::isSuper()) {
            $shopId = self::shopId();

            return $query->withoutGlobalScope(\App\Models\Scopes\ShopScope::class)
                ->where(fn ($q) => $q->where('is_builtin', true)->orWhere('shop_id', $shopId));
        }

        // Role and permission rows carry a shop_id but are not shop-scoped by
        // the model: inside a shop show that shop's rows (and one's own).
        $inShop = Authz::requestedShop($uid);
        if (in_array($table, ['user_shop_roles', 'user_permissions'], true)) {
            $current = self::shopId();
            $own = $table.'.user_id';
            if (self::isSuper() && $inShop === null) {
                return $query;
            }
            if (self::isSuper() || Authz::hasShopRole($uid, $current, self::A)) {
                return $query->where(fn ($q) => $q->where($table.'.shop_id', $current)->orWhere($own, $uid));
            }

            return $query->where($own, $uid);
        }

        if (self::isSuper()) {
            return $query;
        }

        match ($table) {
            'global_roles' => $query->where('user_id', $uid),
            'shop_staff_profiles' => Authz::hasShopRole($uid, self::shopId(), self::A)
                ? $query
                : $query->where($table.'.user_id', $uid),
            'profiles' => $query->where(function ($q) use ($uid) {
                $staff = UserShopRole::withoutGlobalScopes()->whereIn('shop_id', self::shopsWhereAdmin())
                    ->where('status', 'active')->pluck('user_id')->all();
                $q->where('user_id', $uid)->orWhereIn('user_id', $staff);
            }),
            'shops' => $query->whereIn('id', self::memberShops()),
            'store_settings' => Authz::hasAnyRole($uid, self::shopId()) ? $query : $query->whereRaw('1 = 0'),
            'ui_events', 'welcome_emails', 'shop_impersonation_sessions', 'shop_impersonation_tokens' => $query->whereRaw('1 = 0'),
            'access_denial_logs' => Authz::hasShopRole($uid, self::shopId(), self::A) ? $query : $query->whereRaw('1 = 0'),
            // May still hold an SMS gateway API key: the owner's business only.
            'sms_settings' => Authz::isSuperAdmin($uid) ? $query : $query->whereRaw('1 = 0'),
            'inventory_drift_alerts' => Authz::hasShopRole($uid, self::shopId(), self::AM) ? $query : $query->whereRaw('1 = 0'),
            default => $query,
        };

        return $query;
    }

    public static function canWrite(string $table, string $op): bool
    {
        $rule = self::WRITE[$table][self::OPS[$op]] ?? self::X;
        if ($rule === self::X) {
            return false;
        }

        if (in_array($table, ['profiles', 'user_active_shop', 'ui_events'], true) || self::isSuper()) {
            return true;
        }

        if ($rule === self::S) {
            return false;
        }

        $uid = self::uid();
        if ($table === 'shops') {
            return self::shopsWhereAdmin() !== [];
        }

        $shopId = self::shopId();

        // Another shop's admin must not change what the first shop prints.
        if ($table === 'store_settings' && $shopId !== \App\Services\Shop\BusinessSettingsShop::id()) {
            return false;
        }

        return $rule === self::M
            ? Authz::isShopMember($uid, $shopId)
            : Authz::hasShopRole($uid, $shopId, $rule);
    }

    /** Extra row restriction applied to update/delete on top of scopeRead(). */
    public static function scopeWrite(string $table, Builder $query): Builder
    {
        self::scopeRead($table, $query);
        $uid = self::uid();

        if ($table === 'user_active_shop' || ($table === 'profiles' && ! self::isSuper())) {
            return $query->where($table.'.user_id', $uid);
        }

        if ($table === 'units_of_measure') {
            $query->where('is_builtin', false);
        }

        if (! self::isSuper()) {
            if ($table === 'shops') {
                $query->whereIn('id', self::shopsWhereAdmin());
            }
            if ($table === 'units_of_measure') {
                $query->where('shop_id', self::shopId());
            }
            if ($table === 'user_shop_roles') {
                $query->where('role', '!=', 'super_admin');
            }
        }

        return $query;
    }

    /** Validate/normalise a row being inserted (throws) or updated. */
    public static function guardPayload(string $table, array $row, bool $insert): array
    {
        $uid = self::uid();
        $super = self::isSuper();
        $deny = fn () => throw new \RuntimeException("new row violates row-level security policy for table \"{$table}\"");

        // The creator of a record is always the signed-in user.
        if (! $insert) {
            unset($row['created_by']);
        } elseif (in_array('created_by', TableModelMap::newInstance($table)->getFillable(), true)) {
            $row['created_by'] = $uid;
        }

        // Inside a shop, even a super admin writes only to that shop.
        if (self::isShopTable($table) && (! $super || Authz::requestedShop($uid) !== null)) {
            if ($insert) {
                // Staff tables are governed per row shop ("admin of THAT shop").
                $keep = in_array($table, ['user_shop_roles', 'user_permissions'], true)
                    && in_array($row['shop_id'] ?? null, self::shopsWhereAdmin(), true);
                $row['shop_id'] = $keep ? $row['shop_id'] : (self::shopId() ?? $deny());
            } else {
                unset($row['shop_id']);
            }
        }

        if ($table === 'profiles' && ! $super && ($insert ? ($row['user_id'] ?? null) !== $uid : array_key_exists('user_id', $row) && $row['user_id'] !== $uid)) {
            $deny();
        }

        if ($table === 'user_active_shop') {
            if ($insert && ($row['user_id'] ?? null) !== $uid) {
                $deny();
            }
            if (array_key_exists('user_id', $row) && $row['user_id'] !== $uid) {
                $deny();
            }
            if (! empty($row['shop_id']) && ! $super && ! Authz::isShopMember($uid, $row['shop_id'])) {
                $deny();
            }
        }

        if ($table === 'ui_events' && ! empty($row['user_id']) && $row['user_id'] !== $uid) {
            $deny();
        }

        if ($table === 'user_shop_roles' && ! $super && ($row['role'] ?? null) === 'super_admin') {
            $deny();
        }

        if ($table === 'units_of_measure' && ! $super) {
            $row['is_builtin'] = false;
        }

        return $row;
    }

    public static function assertIdentifier(mixed $name): string
    {
        if (! is_string($name) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \RuntimeException('Invalid column name');
        }

        return $name;
    }
}
