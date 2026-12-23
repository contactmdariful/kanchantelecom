<?php

namespace App\Services\Shop;

use App\Models\AuditLog;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Port of the `manage-shop-lifecycle` edge function and the SQL functions
 * behind it (set_shop_status, shop_dependency_report,
 * shop_active_sessions_detail, cleanup_demo_impersonation).
 *
 * Permanent shop deletion (purge_demo_shop) is deliberately not ported:
 * archiving keeps every record.
 */
class ShopLifecycleService
{
    /** report key => table counted by shop_id */
    private const COUNTS = [
        'staff' => 'user_shop_roles', 'active_shop_selections' => 'user_active_shop', 'products' => 'products',
        'categories' => 'categories', 'brands' => 'brands', 'customers' => 'customers', 'suppliers' => 'suppliers',
        'inventory_ledger' => 'inventory_ledger', 'inventory_batches' => 'inventory_batches',
        'inventory_serials' => 'inventory_serials', 'purchase_orders' => 'purchase_orders',
        'goods_receipts' => 'goods_receipts', 'purchase_returns' => 'purchase_returns', 'sales' => 'sales',
        'sales_returns' => 'returns', 'warranty_records' => 'warranty_claims', 'audit_logs' => 'audit_logs',
        'notifications' => 'sms_logs',
    ];

    private const FINANCE = [
        'transactions', 'accounts', 'expenses', 'dues', 'installments', 'due_collections', 'installment_payments',
        'supplier_payments', 'reconciliations', 'daily_closings', 'mobile_banking_services', 'personal_ledger_transactions',
    ];

    /** @return array{0:int,1:array} */
    public function manage(?string $callerId, array $body): array
    {
        if (! $callerId) {
            return [401, ['error' => 'Unauthorized']];
        }
        $isSuper = Authz::isSuperAdmin($callerId);
        if (! $isSuper && ! DB::table('global_roles')->where('user_id', $callerId)->where('role', 'organization_manager')->exists()) {
            return [403, ['error' => 'Forbidden']];
        }
        $action = (string) ($body['action'] ?? '');
        $shopId = (string) ($body['shop_id'] ?? '');
        if ($shopId === '' || $action === '') {
            return [400, ['error' => 'shop_id and action are required']];
        }
        $shop = DB::table('shops')->where('id', $shopId)->first();
        if (! $shop) {
            return [400, ['error' => 'Shop not found']];
        }

        switch ($action) {
            case 'report':
                return [200, ['report' => $this->report($shop)]];
            case 'session_details':
                return [200, ['sessions' => $this->sessions($shopId)]];
            case 'cleanup_sessions':
                if (! $isSuper) {
                    return [403, ['error' => 'Only Super Admin may clean up demo sessions']];
                }
                if (! $shop->is_demo) {
                    return [400, ['error' => 'Cleanup is only permitted for demo shops.']];
                }

                return [200, $this->cleanup($shop, $callerId)];
            case 'suspend':
            case 'archive':
            case 'reactivate':
                $status = ['suspend' => 'suspended', 'archive' => 'archived', 'reactivate' => 'active'][$action];
                DB::table('shops')->where('id', $shopId)->update(['status' => $status, 'updated_at' => now()]);
                AuditLog::create([
                    'entity_type' => 'shop', 'entity_id' => $shopId, 'action' => "shop_{$action}",
                    'user_id' => $callerId, 'shop_id' => $shopId, 'details' => ['status' => $status],
                ]);

                return [200, ['ok' => true, 'status' => $status]];
            case 'purge':
            case 'delete':
                return [400, ['error' => 'Permanent deletion is turned off on this server. Archive the shop instead.']];
            default:
                return [400, ['error' => 'Unknown action']];
        }
    }

    private function report(object $shop): array
    {
        $count = fn (string $table) => DB::table($table)->where('shop_id', $shop->id)->count();
        $r = array_map($count, self::COUNTS);
        $r['active_users'] = $r['active_shop_selections'];
        $r['active_impersonation_sessions'] = DB::table('shop_impersonation_sessions')->where('shop_id', $shop->id)->whereNull('ended_at')->count();
        $r['pending_impersonation_tokens'] = DB::table('shop_impersonation_tokens')->where('shop_id', $shop->id)->whereNull('used_at')->where('expires_at', '>', now())->count();
        $r['finance_transactions'] = array_sum(array_map($count, self::FINANCE));

        $history = array_sum(array_map(fn ($k) => $r[$k], [
            'products', 'customers', 'suppliers', 'inventory_ledger', 'inventory_batches', 'inventory_serials',
            'purchase_orders', 'goods_receipts', 'purchase_returns', 'sales', 'sales_returns',
            'finance_transactions', 'warranty_records',
        ])) > 0;
        $staff = $r['staff'] > 0;
        $sessions = $r['active_impersonation_sessions'] + $r['pending_impersonation_tokens'] > 0;
        $warning = $r['active_shop_selections'] + $r['categories'] + $r['brands'] + $r['audit_logs'] + $r['notifications'] > 0;

        return $r + [
            'is_demo' => (bool) $shop->is_demo,
            'has_any_history' => $history, 'has_active_staff' => $staff,
            'has_active_sessions' => $sessions, 'has_active_users' => $sessions,
            'deletable' => (bool) $shop->is_demo && ! $history && ! $staff && ! $sessions,
            'risk_level' => $history || $staff || $sessions ? 'critical' : ($warning ? 'warning' : 'safe'),
        ];
    }

    private function sessions(string $shopId): array
    {
        $rows = [];
        $add = function (string $type, $list, string $status) use (&$rows) {
            foreach ($list as $s) {
                $p = DB::table('profiles')->where('user_id', $s->user_id)->first();
                $rows[] = [
                    'session_type' => $type, 'user_id' => $s->user_id,
                    'user_name' => $p->full_name ?? $p->email ?? $s->user_id, 'user_email' => $p->email ?? null,
                    'role' => DB::table('global_roles')->where('user_id', $s->user_id)->value('role') ?? 'user',
                    'started_at' => $s->at ?? null, 'last_activity' => $s->at ?? null, 'status' => $status,
                ];
            }
        };
        $add('impersonation', DB::table('shop_impersonation_sessions')->where('shop_id', $shopId)->whereNull('ended_at')
            ->get(['actor_user_id as user_id', 'started_at as at']), 'active');
        $add('token', DB::table('shop_impersonation_tokens')->where('shop_id', $shopId)->whereNull('used_at')->where('expires_at', '>', now())
            ->get(['actor_user_id as user_id', 'created_at as at']), 'pending');
        $add('active_shop', DB::table('user_active_shop')->where('shop_id', $shopId)->get(['user_id']), 'selected');

        return $rows;
    }

    private function cleanup(object $shop, string $callerId): array
    {
        return DB::transaction(function () use ($shop, $callerId) {
            $ended = DB::table('shop_impersonation_sessions')->where('shop_id', $shop->id)->whereNull('ended_at')->update(['ended_at' => now()]);
            $expired = DB::table('shop_impersonation_tokens')->where('shop_id', $shop->id)->whereNull('used_at')->update(['used_at' => now()]);
            $cleared = DB::table('user_active_shop')->where('shop_id', $shop->id)->delete();
            $counts = ['ended_sessions' => $ended, 'expired_tokens' => $expired, 'cleared_selections' => $cleared];
            AuditLog::create([
                'entity_type' => 'shop', 'entity_id' => $shop->id, 'action' => 'cleanup_demo_sessions',
                'user_id' => $callerId, 'shop_id' => $shop->id, 'details' => $counts,
            ]);

            return ['ok' => true] + $counts + ['report' => $this->report($shop)];
        });
    }
}
