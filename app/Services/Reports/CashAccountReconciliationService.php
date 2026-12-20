<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Transaction;

/**
 * Faithful port of get_cash_account_reconciliation(_account_id, _date_from,
 * _date_to). Deliberately has NO authorization/ownership check at all,
 * matching the original exactly (SECURITY DEFINER, no caller/shop check
 * whatsoever - any authenticated caller can reconcile any account).
 *
 * withoutShopScope() throughout: Account/Transaction/DailyClosing all
 * carry the BelongsToShop/ShopScope global scope, which would otherwise
 * zero this out for a caller with no active shop, or wrongly restrict it
 * to the caller's own shop - neither of which the original does.
 *
 * Two distinct balance concepts, both from the original:
 * - opening_balance/closing_balance: the period-scoped "SSOT" snapshot-
 *   preferring balance as of _date_from (same algorithm as
 *   get_account_opening_balance / AccountPeriodSummaryService's
 *   inlineOpeningBalance()), plus period cash_in/cash_out.
 * - variance: realtime_balance (the account's raw current_balance) minus
 *   a SEPARATE, date-unbounded computation: opening_balance + the net of
 *   EVERY active transaction ever recorded for the account (not just
 *   those before _date_from) - a drift detector against the account's
 *   entire lifetime ledger, independent of the _date_from/_date_to the
 *   caller passed in for the other four columns.
 */
class CashAccountReconciliationService
{
    public function run(string $accountId, string $dateFrom, string $dateTo): array
    {
        $opening = $this->snapshotOpeningBalance($accountId, $dateFrom);

        $cashIn = (float) Transaction::withoutShopScope()->where('account_id', $accountId)
            ->where('status', 'active')
            ->where('date', '>=', $dateFrom)->where('date', '<=', $dateTo)
            ->where('type', 'credit')->sum('amount');

        $cashOut = (float) Transaction::withoutShopScope()->where('account_id', $accountId)
            ->where('status', 'active')
            ->where('date', '>=', $dateFrom)->where('date', '<=', $dateTo)
            ->where('type', 'debit')->sum('amount');

        $account = Account::withoutShopScope()->find($accountId);
        $realtimeBalance = $account !== null ? (float) $account->current_balance : null;

        $lifetimeNet = (float) Transaction::withoutShopScope()->where('account_id', $accountId)
            ->where('status', 'active')->get()
            ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);
        $lifetimeExpected = (float) ($account?->opening_balance ?? 0) + $lifetimeNet;
        $variance = $realtimeBalance !== null ? $realtimeBalance - $lifetimeExpected : null;

        return [
            'opening_balance' => round($opening, 2),
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'closing_balance' => round($opening + $cashIn - $cashOut, 2),
            'realtime_balance' => $realtimeBalance,
            'variance' => $variance !== null ? round($variance, 2) : null,
        ];
    }

    /** Same snapshot-preferring algorithm as get_account_opening_balance. */
    private function snapshotOpeningBalance(string $accountId, string $asOfDate): float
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
