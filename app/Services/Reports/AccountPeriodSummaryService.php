<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Transaction;
use App\Services\Authz;

/**
 * Faithful port of get_account_period_summary(_account_id, _date_from, _date_to).
 *
 * Two modes, BOTH with no shop/ownership check at all in the original
 * (confirmed via pg_get_functiondef: this function and the
 * get_account_opening_balance() it delegates to for the single-account
 * branch have zero auth/shop checks whatsoever):
 * - _account_id given: opening balance for that one account via
 *   inlineOpeningBalance() below (NOT AccountStatementService::
 *   openingBalance(), which was built for get_account_daily_summary - a
 *   different original function that DOES assert shop ownership; reusing
 *   it here would wrongly throw for an account outside the caller's
 *   active shop, or for a caller with no active shop at all, neither of
 *   which the real get_account_period_summary ever does), plus inflow/
 *   outflow from that account's active transactions in range.
 * - _account_id null: aggregate across every account in the caller's
 *   active shop (v_shop) - and, faithfully preserving the original's
 *   edge case, if the caller has NO active shop set, v_shop is NULL
 *   and the original's `(v_shop IS NULL OR a.shop_id = v_shop)` filter
 *   becomes a no-op, summing across every account in every shop. That
 *   edge case is reproduced here rather than "fixed" into a stricter
 *   per-shop scope, since it was already the original's own behavior.
 *
 * $accountType (new, NOT present in the original Postgres function --
 * added 2026-12-21 as part of the client-reported "opening/closing
 * balance vs real-time balance don't match" audit): when the caller
 * filters the Daily Financial report by account type without picking
 * one specific account, src/pages/DailyFinancial.tsx's "real-time total
 * balance" tile sums ONLY accounts of that type
 * (accounts.account_type = filter), but this RPC -- in BOTH the
 * original Postgres function and the first faithful Laravel port --
 * always aggregated across every account of the shop regardless of
 * type, since the original function never accepted a type filter at
 * all. Verified live in production: for a shop with accounts split
 * across cash/bank/mobile_banking/mobile_recharge, this produced a
 * large, persistent, easily-reproduced mismatch between the displayed
 * opening/closing balance and the real-time balance total whenever an
 * account-type filter was active with no specific account selected --
 * exactly the symptom reported. Since this is a real, large,
 * consistently-reproducible accounting-report inconsistency (not an
 * edge case), it is fixed here by accepting an optional account_type
 * filter and applying it to the same account set used for both the
 * opening-balance aggregation and the inflow/outflow transaction sum,
 * so the two numbers the user compares are always computed over the
 * same set of accounts. Passing null (the default) reproduces the
 * original's unfiltered behavior exactly -- no change for any existing
 * caller that doesn't pass this new argument.
 *
 * Both branches use withoutShopScope() throughout: Account/Transaction/
 * DailyClosing all carry the BelongsToShop/ShopScope global scope, which
 * for an authenticated non-super-admin caller with no active shop forces
 * a 1=0 filter (default-deny) - the opposite of this RPC's genuinely
 * unscoped/no-op-on-null-shop original behavior. Left in place, that
 * scope would silently zero out results for exactly the callers (no
 * active shop, or querying another shop's account_id) the original
 * leaves wide open.
 */
class AccountPeriodSummaryService
{
    public function run(?string $callerId, ?string $accountId, string $dateFrom, string $dateTo, ?string $accountType = null): array
    {
        if ($accountId) {
            $opening = $this->inlineOpeningBalance($accountId, $dateFrom);

            $inflow = (float) Transaction::withoutShopScope()->where('account_id', $accountId)
                ->where('status', 'active')
                ->where('date', '>=', $dateFrom)
                ->where('date', '<=', $dateTo)
                ->where('type', 'credit')
                ->sum('amount');

            $outflow = (float) Transaction::withoutShopScope()->where('account_id', $accountId)
                ->where('status', 'active')
                ->where('date', '>=', $dateFrom)
                ->where('date', '<=', $dateTo)
                ->where('type', 'debit')
                ->sum('amount');
        } else {
            $shopId = Authz::currentShopId($callerId);

            $accountsQuery = Account::withoutShopScope();
            if ($shopId !== null) {
                $accountsQuery->where('shop_id', $shopId);
            }
            if ($accountType !== null && $accountType !== '') {
                $accountsQuery->where('account_type', $accountType);
            }
            $accountIds = $accountsQuery->pluck('id');

            $opening = 0.0;
            foreach ($accountIds as $aid) {
                $opening += $this->inlineOpeningBalance($aid, $dateFrom);
            }

            $txQuery = Transaction::withoutShopScope()->whereIn('account_id', $accountIds)
                ->where('status', 'active')
                ->where('date', '>=', $dateFrom)
                ->where('date', '<=', $dateTo);

            $inflow = (float) (clone $txQuery)->where('type', 'credit')->sum('amount');
            $outflow = (float) (clone $txQuery)->where('type', 'debit')->sum('amount');
        }

        return [
            'opening_balance' => round($opening, 2),
            'inflow' => round((float) $inflow, 2),
            'outflow' => round((float) $outflow, 2),
            'closing_balance' => round($opening + (float) $inflow - (float) $outflow, 2),
        ];
    }

    /**
     * Same snapshot-preferring algorithm as
     * AccountStatementService::openingBalance(), but without that
     * method's shop-ownership assertion - used only for the aggregate
     * branch above, where the account is already known to belong to
     * the shop being summed (or no shop filter applies at all).
     */
    private function inlineOpeningBalance(string $accountId, string $asOfDate): float
    {
        $closing = DailyClosing::withoutShopScope()->where('account_id', $accountId)
            ->where('date', '<', $asOfDate)
            ->orderByDesc('date')
            ->first(['date', 'closing_balance']);

        if ($closing) {
            return (float) $closing->closing_balance;
        }

        $account = Account::withoutShopScope()->find($accountId);
        $net = (float) Transaction::withoutShopScope()->where('account_id', $accountId)->where('status', 'active')
            ->where('date', '<', $asOfDate)
            ->get()
            ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);

        return (float) ($account?->opening_balance ?? 0) + $net;
    }
}
