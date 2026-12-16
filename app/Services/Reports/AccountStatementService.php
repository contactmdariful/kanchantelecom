<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

/**
 * Port of get_account_daily_summary(shop, account_id, date_from, date_to)
 * and get_account_opening_balance(shop, account_id, as_of_date).
 *
 * Range cap: the original rejects ranges over 1100 days (~3 years) to
 * bound the per-day loop's cost; reproduced verbatim here rather than
 * silently truncating, since a silently-shortened statement is more
 * dangerous (looks complete, isn't) than a clear error.
 */
class AccountStatementService
{
    private const MAX_RANGE_DAYS = 1100;

    /**
     * Opening balance as of a given date: prefers the most recent
     * daily_closings snapshot strictly before as_of_date (closing_balance
     * for that earlier day), falling back to account.opening_balance plus
     * the net of every active transaction strictly before as_of_date when
     * no closing snapshot exists yet. This mirrors the original function's
     * "snapshot-preferring" strategy exactly: snapshots are fast and
     * authoritative once a day has been locked via a daily closing; before
     * that, we fall back to a full ledger replay.
     */
    public function openingBalance(?string $uid, string $accountId, string $asOfDate): float
    {
        $shopId = $this->shop($uid);
        $this->assertOwnsAccount($shopId, $accountId);

        $closing = DailyClosing::where('shop_id', $shopId)->where('account_id', $accountId)
            ->where('date', '<', $asOfDate)
            ->orderByDesc('date')
            ->first(['date', 'closing_balance']);

        if ($closing) {
            return (float) $closing->closing_balance;
        }

        $account = Account::where('shop_id', $shopId)->findOrFail($accountId);
        $net = (float) Transaction::where('account_id', $accountId)->where('status', 'active')
            ->where('date', '<', $asOfDate)
            ->get()
            ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);

        return (float) ($account->opening_balance ?? 0) + $net;
    }

    /**
     * Day-by-day statement: opening balance for date_from (via openingBalance()
     * above), then for each day in range an inflow/outflow/closing-balance row
     * plus the individual active transactions that day, running balance
     * carried forward exactly as the original per-day loop does.
     */
    public function dailySummary(?string $uid, string $accountId, string $dateFrom, string $dateTo): array
    {
        $shopId = $this->shop($uid);
        $this->assertOwnsAccount($shopId, $accountId);

        $from = Carbon::parse($dateFrom)->startOfDay();
        $to = Carbon::parse($dateTo)->startOfDay();
        if ($to->lt($from)) {
            throw new \RuntimeException('date_to must not be before date_from.');
        }
        $spanDays = $from->diffInDays($to) + 1;
        if ($spanDays > self::MAX_RANGE_DAYS) {
            throw new \RuntimeException(
                'Date range too large: maximum '.self::MAX_RANGE_DAYS.' days per statement request.'
            );
        }

        $running = $this->openingBalance($uid, $accountId, $dateFrom);

        $txns = Transaction::where('account_id', $accountId)->where('status', 'active')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date')->orderBy('created_at')->orderBy('id')
            ->get();

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $dateStr = $d->toDateString();
            $openingForDay = $running;
            $dayTxns = $txns->filter(fn ($t) => $t->date->toDateString() === $dateStr)->values();

            $inflow = (float) $dayTxns->where('type', 'credit')->sum(fn ($t) => (float) $t->amount);
            $outflow = (float) $dayTxns->where('type', 'debit')->sum(fn ($t) => (float) $t->amount);
            $running = $openingForDay + $inflow - $outflow;

            $days[] = [
                'date' => $dateStr,
                'opening' => $openingForDay,
                'inflow' => $inflow,
                'outflow' => $outflow,
                'closing' => $running,
                'transactions' => $dayTxns->map(fn ($t) => [
                    'id' => $t->id,
                    'type' => $t->type,
                    'amount' => (float) $t->amount,
                    'description' => $t->description,
                    'reference_type' => $t->reference_type,
                    'reference_id' => $t->reference_id,
                ])->values(),
            ];
        }

        return [
            'accountId' => $accountId,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'openingBalance' => $days[0]['opening'] ?? $running,
            'closingBalance' => $running,
            'days' => $days,
        ];
    }

    private function assertOwnsAccount(string $shopId, string $accountId): void
    {
        if (!Account::where('shop_id', $shopId)->where('id', $accountId)->exists()) {
            throw new AuthorizationException('Account does not belong to the active shop.');
        }
    }

    private function shop(?string $uid): string
    {
        $shopId = Authz::currentShopId($uid);
        if ($shopId === null) {
            throw new AuthorizationException('No active shop context. Please select a shop first.');
        }

        return $shopId;
    }
}
