<?php

namespace App\Services\Audit;

use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of audit_account_reconciliation(). Scoped to the caller's
 * OWN current_shop_id() in the original, with NO super_admin bypass
 * (unlike most other RPCs) - a super_admin with no active shop set gets
 * zero rows here just like any other caller with no active shop, since
 * `a.shop_id = public.current_shop_id()` never matches a NULL shop_id.
 * Built on raw DB::table() (not Eloquent) specifically so the usual
 * ShopScope global scope - which DOES bypass for super_admins - cannot
 * accidentally widen this RPC's result for a super_admin caller beyond
 * what the original SQL actually returns for them.
 */
class AccountReconciliationAuditService
{
    public function run(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        if ($shopId === null) {
            return [];
        }

        $txAgg = DB::table('transactions')
            ->where('shop_id', $shopId)
            ->selectRaw("account_id,
                SUM(CASE WHEN status = 'active' THEN (CASE WHEN type = 'credit' THEN amount ELSE -amount END) ELSE 0 END) AS active_sum,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN status <> 'active' THEN 1 ELSE 0 END) AS voided_count")
            ->groupBy('account_id')
            ->get()
            ->keyBy('account_id');

        return DB::table('accounts')->where('shop_id', $shopId)->orderBy('name')
            ->get(['id', 'name', 'shop_id', 'opening_balance', 'current_balance'])
            ->map(function ($a) use ($txAgg) {
                $t = $txAgg->get($a->id);
                $activeSum = (float) ($t->active_sum ?? 0);
                $openingBalance = (float) ($a->opening_balance ?? 0);
                $expectedBalance = $openingBalance + $activeSum;
                $actualBalance = (float) ($a->current_balance ?? 0);

                return [
                    'account_id' => $a->id,
                    'account_name' => $a->name,
                    'shop_id' => $a->shop_id,
                    'opening_balance' => $openingBalance,
                    'active_sum' => $activeSum,
                    'expected_balance' => $expectedBalance,
                    'actual_balance' => $actualBalance,
                    'variance' => $actualBalance - $expectedBalance,
                    'active_txn_count' => (int) ($t->active_count ?? 0),
                    'voided_txn_count' => (int) ($t->voided_count ?? 0),
                ];
            })->values()->all();
    }
}
