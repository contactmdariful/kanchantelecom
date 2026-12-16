<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Models\Transaction;

/**
 * Faithful Laravel port of the Postgres trigger stack that is the REAL
 * source of truth for accounts.current_balance -- discovered live on
 * 2026-12-16 while investigating cancel_purchase/edit_purchase, which
 * (like complete_pos_sale, create_quick_purchase, post_return_settlement)
 * each do BOTH an INSERT/DELETE on `transactions` (which fires
 * sync_account_balance, ported as SyncsAccountBalance on the Transaction
 * model) AND a direct `UPDATE accounts SET current_balance = ...`.
 *
 * At first this looked like a double-application bug. It is not: in the
 * live schema, `accounts.current_balance`/`opening_balance` has a THIRD
 * trigger layer sitting on the `accounts` table itself:
 *
 *   trg_accounts_derive_balance   (BEFORE UPDATE OF current_balance,
 *                                   opening_balance -> accounts_derive_balance())
 *     Ignores whatever value is being written and recomputes
 *     NEW.current_balance := opening_balance + SUM(active transactions)
 *     from scratch, every single time. This makes current_balance fully
 *     idempotent/self-healing: it doesn't matter how many times, or by
 *     what delta, something tries to update it -- the final value is
 *     always the ledger truth.
 *
 *   trg_accounts_non_negative_balance (BEFORE UPDATE OF current_balance
 *                                   -> enforce_non_negative_account_balance())
 *     After the recompute above runs, raises `insufficient_account_balance`
 *     if the (correct, recomputed) balance would be negative and lower
 *     than it was before -- unless an explicit admin override is set
 *     (Postgres GUC app.allow_negative_balance='on'; ported here as
 *     Account::$allowNegativeBalance).
 *
 *   trg_accounts_log_balance_change (AFTER UPDATE OF current_balance
 *                                   -> log_account_balance_change())
 *     Writes an audit_logs row (action='balance_change') with
 *     before/after/amount/direction whenever current_balance actually
 *     changed.
 *
 * Verified against live production data (read-only): for every
 * high-traffic account, current_balance exactly equals
 * opening_balance + SUM(active transactions) -- zero drift across
 * thousands of transactions -- confirming this is the system's real,
 * continuously-exercised balance invariant, not a dormant/unused trigger.
 *
 * This Laravel port keeps the SAME end state (current_balance is always
 * exactly re-derived from the ledger, with the same negative-balance
 * guard and the same audit trail) but folds it into ONE mechanism
 * instead of three layered triggers: every save() of an existing Account
 * recomputes current_balance from the ledger, guards against going
 * negative, and logs the change if any. SyncsAccountBalance (on
 * Transaction) no longer needs to compute an incremental delta itself --
 * it only needs to know *which* account(s) to re-save, and this trait
 * takes care of making the saved value correct.
 */
trait DerivesAccountBalance
{
    /**
     * Real PHP property (not an Eloquent attribute) -- holds the
     * pre-recompute balance across the saving -> saved lifecycle so the
     * saved-event audit log can report an accurate before/after, since
     * Eloquent syncs getOriginal() to the new value immediately after a
     * successful save.
     */
    protected $balanceBeforeSave = null;

    /**
     * Mirrors Postgres' `app.allow_negative_balance` session GUC: an
     * explicit, temporary override for corrections/migrations/opening
     * balances, never used by ordinary application code paths.
     */
    public static bool $allowNegativeBalance = false;

    public static function withNegativeBalanceAllowed(callable $callback)
    {
        $previous = self::$allowNegativeBalance;
        self::$allowNegativeBalance = true;
        try {
            return $callback();
        } finally {
            self::$allowNegativeBalance = $previous;
        }
    }

    public static function bootDerivesAccountBalance(): void
    {
        static::saving(function ($account) {
            if (!$account->exists) {
                // New account: current_balance should simply equal
                // opening_balance (no transactions can reference it yet).
                return;
            }

            $before = $account->getOriginal('current_balance');
            $before = $before === null ? 0.0 : (float) $before;

            $derived = $account->computeDerivedBalance();

            $account->current_balance = $derived;
            $account->balanceBeforeSave = $before;

            if (
                !self::$allowNegativeBalance
                && $derived < 0
                && $derived < $before
            ) {
                $needed = $before - $derived;
                throw new \RuntimeException(sprintf(
                    'insufficient_account_balance: account "%s" has only %.2f available, needs %.2f',
                    $account->name,
                    $before,
                    $needed,
                ));
            }
        });

        static::saved(function ($account) {
            $before = $account->balanceBeforeSave;
            $account->balanceBeforeSave = null;

            if ($before === null) {
                return;
            }

            $after = (float) $account->current_balance;

            if (abs($after - $before) < 0.005) {
                return;
            }

            $delta = $after - $before;

            AuditLog::create([
                'shop_id' => $account->shop_id,
                // Mirrors Postgres' auth.uid(): the currently authenticated
                // request user, same source every other audit-log write in
                // this codebase uses (e.g. CancelSaleService, EditSaleFinancialService).
                'user_id' => auth()->id(),
                'action' => 'balance_change',
                'entity_type' => 'account',
                'entity_id' => $account->id,
                'details' => [
                    'account_name' => $account->name,
                    'balance_before' => round($before, 2),
                    'balance_after' => round($after, 2),
                    'amount' => round(abs($delta), 2),
                    'direction' => $delta >= 0 ? 'credit' : 'debit',
                ],
            ]);
        });
    }

    /**
     * Port of accounts_derive_balance(): opening_balance + SUM of this
     * account's active transactions (credit - debit).
     */
    public function computeDerivedBalance(): float
    {
        $sum = Transaction::withoutShopScope()
            ->where('account_id', $this->id)
            ->where('status', 'active')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END), 0) AS net")
            ->value('net');

        return (float) ($this->opening_balance ?? 0) + (float) $sum;
    }

    /**
     * Force a recompute+save of this account's balance. Used by
     * SyncsAccountBalance after a transaction touching this account is
     * created/updated/deleted, and available as a manual repair tool
     * (mirrors reconcile_all_account_balances() for a single account).
     */
    public function touchBalance(): void
    {
        // Assigning the same value wouldn't mark the attribute dirty, so
        // the saving hook (which always recomputes regardless of dirty
        // state) is what actually guarantees correctness here -- this
        // call just needs to make it through save()'s lifecycle.
        $this->save();
    }
}
