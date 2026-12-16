<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Transaction;
use App\Services\Authz;

/**
 * Faithful port of get_account_period_summary(_account_id, _date_from, _date_to).
 *
 * Two modes:
 * - _account_id given: opening balance for that one account (reuses
 *   AccountStatementService::openingBalance(), already ported/verified
 *   for get_account_opening_balance), plus inflow/outflow from that
 *   account's active transactions in range.
 * - _account_id null: aggregate across every account in the caller's
 *   active shop (v_shop) - and, faithfully preserving the original's
 *   edge case, if the caller has NO active shop set, v_shop is NULL
 *   and the original's `(v_shop IS NULL OR a.shop_id = v_shop)` filter
 *   becomes a no-op, summing across every account in every shop. That
 *   edge case is reproduced here rather than "fixed" into a stricter
 *   per-shop scope, since it was already the original's own behavior.
 */
class AccountPeriodSummaryService
{
    public function run(?string $callerId, ?string $accountId, string $dateFrom, string $dateTo): array
    {
        if ($accountId) {
            $opening = app(AccountStatementService::class)->openingBalance($callerId, $accountId, $dateFrom);

            $inflow = (float) Transaction::where('account_id', $accountId)
                ->where('status', 'active')
                ->where('date', '>=', $dateFrom)
                ->where('date', '<=', $dateTo)
                ->where('type', 'credit')
                ->sum('amount');

            $outflow = (float) Transaction::where('account_id', $accountId)
                ->where('status', 'active')
                ->where('date', '>=', $dateFrom)
                ->where('date', '<=', $dateTo)
                ->where('type', 'debit')
                ->sum('amount');
        } else {
            $shopId = Authz::currentShopId($callerId);

            $accountsQuery = Account::query();
            if ($shopId !== null) {
                $accountsQuery->where('shop_id', $shopId);
            }
            $accountIds = $accountsQuery->pluck('id');

            $opening = 0.0;
            foreach ($accountIds as $aid) {
                $opening += $this->inlineOpeningBalance($aid, $dateFrom);
            }

            $txQuery = Transaction::query()->whereIn('account_id', $accountIds)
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
        $closing = DailyClosing::where('account_id', $accountId)
            ->where('date', '<', $asOfDate)
            ->orderByDesc('date')
            ->first(['date', 'closing_balance']);

        if ($closing) {
            return (float) $closing->closing_balance;
        }

        $account = Account::find($accountId);
        $net = (float) Transaction::where('account_id', $accountId)->where('status', 'active')
            ->where('date', '<', $asOfDate)
            ->get()
            ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);

        return (float) ($account?->opening_balance ?? 0) + $net;
    }
}
