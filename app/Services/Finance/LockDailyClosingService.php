<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\DailyClosing;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Faithful Laravel port of lock_daily_closing(_payload jsonb) (see
 * .schema_raw/functions pulled live from Supabase on 2026-12-21 while
 * investigating the client's reported "opening/closing/real-time balance
 * don't match" complaint). This RPC had never been ported to Laravel at
 * all (confirmed: RpcDispatcher only wired unlock_daily_closing, its
 * sibling) -- a genuine missing-feature gap, parallel in kind to the
 * business_invoice_no trigger gap found in the same audit, though this one
 * was never actually exercised by any client (daily_closings has zero rows
 * in both the original Postgres table and the migrated MySQL table), so it
 * is not itself the cause of the reported balance mismatch (that was
 * AccountPeriodSummaryService ignoring the account-type filter -- see that
 * class's docblock) but is still a correctness gap worth closing as part
 * of the broader audit the client asked for.
 *
 * Every number in the payload (opening_balance, inflow, outflow,
 * closing_balance, cash_sales, online_sales, total_sales,
 * total_due_collected, total_inst_collected, total_expenses,
 * total_refunds, payment_breakdown, account_breakdown) is computed
 * CLIENT-SIDE by src/pages/reports/DailyClosingReport.tsx and simply
 * stored verbatim -- the original function does no server-side
 * recomputation of these figures at all, it only validates the caller is
 * a manager, resolves/validates the account (if any), checks no closing
 * already exists for this shop/date/account, generates the closing_no,
 * inserts the row, and writes an audit log entry. This port does exactly
 * the same, nothing more.
 *
 * Key-naming note: the original Postgres function reads its payload keys
 * WITHOUT an underscore prefix ($payload->>'date', ->>'account_id', etc),
 * but src/pages/reports/DailyClosingReport.tsx's lockMutation sends keys
 * WITH an underscore prefix (_date, _account_id, _opening_balance, ...) --
 * a pre-existing frontend/backend naming mismatch that predates this port
 * (same class of issue already noted for get_cash_account_reconciliation's
 * caller). Since this feature has never actually been used (zero rows
 * ever, in either the original or migrated table) there is no real prior
 * behavior to stay faithful to, and reproducing that mismatch here would
 * make a first-time Laravel implementation of this feature silently
 * ignore the caller's chosen date/account on every single use. Both key
 * spellings are therefore accepted below, matching the "accept multiple
 * spellings" convention RpcDispatcher already uses elsewhere for
 * pre-existing frontend naming inconsistencies.
 */
class LockDailyClosingService
{
    public function run(?string $uid, array $payload): array
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            abort(403, 'Only managers can lock closings');
        }

        $get = fn (string $key) => $payload['_'.$key] ?? $payload[$key] ?? null;

        $date = $get('date');
        $date = $date ? Carbon::parse($date)->toDateString() : BdDate::today();

        $accountId = $get('account_id');
        $accountId = ($accountId === '' ) ? null : $accountId;

        if ($accountId !== null) {
            $account = Account::withoutShopScope()->find($accountId);
            if ($account === null || $account->shop_id !== $shopId) {
                abort(403, 'Account belongs to a different shop');
            }
        }

        $exists = DailyClosing::withoutShopScope()
            ->where('shop_id', $shopId)
            ->where('date', $date)
            ->where(function ($q) use ($accountId) {
                if ($accountId !== null) {
                    $q->where('account_id', $accountId);
                } else {
                    $q->whereNull('account_id');
                }
            })
            ->exists();

        if ($exists) {
            throw new \RuntimeException('A closing already exists for this shop/date/account');
        }

        $closingNo = 'DC-'.Carbon::parse($date)->format('Ymd').'-'.substr(str_replace('-', '', (string) Str::uuid()), 0, 6);

        $num = function (string $key) use ($get) {
            $v = $get($key);

            return $v === null ? 0.0 : (float) $v;
        };

        $notes = $get('notes');

        $closing = DailyClosing::create([
            'shop_id' => $shopId,
            'closing_no' => $closingNo,
            'date' => $date,
            'account_id' => $accountId,
            'opening_balance' => $num('opening_balance'),
            'inflow' => $num('inflow'),
            'outflow' => $num('outflow'),
            'closing_balance' => $num('closing_balance'),
            'cash_sales' => $num('cash_sales'),
            'online_sales' => $num('online_sales'),
            'total_sales' => $num('total_sales'),
            'total_due_collected' => $num('total_due_collected'),
            'total_inst_collected' => $num('total_inst_collected'),
            'total_expenses' => $num('total_expenses'),
            'total_refunds' => $num('total_refunds'),
            'payment_breakdown' => $get('payment_breakdown') ?? [],
            'account_breakdown' => $get('account_breakdown') ?? [],
            'locked_at' => now(),
            'locked_by' => $uid,
            'notes' => ($notes !== null && $notes !== '') ? $notes : null,
            'created_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $uid,
            'entity_type' => 'daily_closing',
            'entity_id' => $closing->id,
            'action' => 'lock',
            'details' => [
                'closing_no' => $closingNo,
                'date' => $date,
                'account_id' => $accountId,
            ],
        ]);

        return ['id' => $closing->id, 'closing_no' => $closingNo];
    }
}
