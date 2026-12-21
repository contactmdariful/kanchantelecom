<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of update_account_balance(p_account_id uuid, p_delta
 * numeric). Requires an active shop (assert_active_shop() equivalent).
 * The target account must belong to the caller's own active shop - no
 * role check beyond active-shop-membership is performed, matching the
 * original exactly (any shop member, not just admin/manager, may call
 * this).
 *
 * The original function does a raw `UPDATE accounts SET current_balance
 * = current_balance + p_delta ...`, but the live schema has a
 * BEFORE UPDATE OF current_balance trigger (trg_accounts_derive_balance,
 * see App\Models\Concerns\DerivesAccountBalance for the full writeup)
 * that ALWAYS fires synchronously inside that same UPDATE statement and
 * unconditionally recomputes current_balance from the ledger
 * (opening_balance + SUM(active transactions)), discarding whatever
 * delta was requested. So in the original system p_delta is, in effect,
 * ignored -- the real effect of calling this RPC is just "recompute
 * this account's balance from the ledger now", with the non-negative
 * guard and audit-log trigger (also BEFORE/AFTER UPDATE OF
 * current_balance) firing as part of the same recompute.
 *
 * Earlier this was ported as a literal `->increment('current_balance',
 * $delta)` on the query builder. That is NOT equivalent here: a
 * builder-level increment() issues its own UPDATE without going through
 * the Account model's save() lifecycle, so DerivesAccountBalance's
 * `saving` hook (the ONLY place that recompute/guard/audit logic lives
 * in this port) never ran. The delta was applied raw and PERSISTED,
 * double-counting on top of whatever SyncsAccountBalance had already
 * correctly applied when the caller's own matching `transactions` row
 * was inserted moments earlier (every real caller -- e.g.
 * usePayInstallment -- creates that transaction first, then calls this
 * RPC). Confirmed via usePayInstallment: it is the ONLY frontend caller
 * of this RPC, and it always posts the `transactions` row first, so by
 * the time this runs the ledger already reflects the payment -- a
 * ledger-recompute at this point is a no-op delta-wise, exactly
 * matching the original trigger's effect. Fixed by routing through
 * touchBalance() (save()), so the SAME single mechanism that backs
 * every other balance-affecting write in this codebase also backs this
 * RPC, instead of a second, divergent, non-self-healing code path.
 */
class UpdateAccountBalanceService
{
    public function run(?string $uid, string $accountId, float|int|string $delta): string
    {
        $shopId = Authz::assertActiveShop($uid);

        return DB::transaction(function () use ($accountId, $shopId) {
            $account = Account::withoutShopScope()->where('id', $accountId)->lockForUpdate()->first();
            if (! $account) {
                abort(404, 'Account not found');
            }

            if ($account->shop_id !== $shopId) {
                abort(403, 'Account belongs to a different shop');
            }

            $account->touchBalance();

            return (string) $account->refresh()->current_balance;
        });
    }
}
