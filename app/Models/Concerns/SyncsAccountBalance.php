<?php

namespace App\Models\Concerns;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres trigger trg_transactions_balance_sync
 * (AFTER INSERT OR UPDATE OR DELETE ON transactions, function
 * sync_account_balance() -- see .schema_raw/functions/due_collection_rpcs.sql
 * for the original source, pulled live from Supabase on 2026-12-16).
 *
 * This is the ONLY place a service should need to touch
 * accounts.current_balance -- no service should increment/decrement it,
 * or set it, directly. In the original system every balance change,
 * including voiding/un-voiding a transaction, changing its account, or
 * deleting it, flowed through this one trigger.
 *
 * Originally this trait computed the balance delta itself. That was
 * revised on 2026-12-16 after discovering that accounts.current_balance's
 * REAL source of truth in the live system is a second trigger layer on
 * the `accounts` table itself (trg_accounts_derive_balance), which
 * recomputes current_balance from scratch as
 * opening_balance + SUM(active transactions) on every save, regardless
 * of what delta anything tried to apply -- see
 * App\Models\Concerns\DerivesAccountBalance for the full writeup and the
 * live-data verification (zero drift across thousands of transactions)
 * that led to this. This trait's job is now only to know WHICH
 * account(s) are affected by a transactions-table change and ask them to
 * recompute; DerivesAccountBalance guarantees the value saved is correct,
 * guards against going negative, and writes the audit-log entry.
 */
trait SyncsAccountBalance
{
    /**
     * Real PHP property (not an Eloquent attribute): captures the
     * pre-update account_id in `updating` (while getOriginal() still
     * holds the true old value) so `updated` -- which fires AFTER the
     * row's own UPDATE has actually persisted, so the recompute SUM sees
     * the new state -- knows whether the account changed. Eloquent syncs
     * getOriginal() to the new value immediately once the save succeeds,
     * so reading getOriginal() inside `updated` itself would be too late.
     */
    protected $oldAccountIdForSync = null;

    public static function bootSyncsAccountBalance(): void
    {
        static::created(function ($tx) {
            self::touchAccount($tx->account_id);
        });

        static::updating(function ($tx) {
            $tx->oldAccountIdForSync = $tx->getOriginal('account_id');
        });

        static::updated(function ($tx) {
            $oldAccountId = $tx->oldAccountIdForSync;
            $tx->oldAccountIdForSync = null;
            $newAccountId = $tx->account_id;

            self::touchAccount($oldAccountId);
            if ($newAccountId !== $oldAccountId) {
                self::touchAccount($newAccountId);
            }
        });

        static::deleted(function ($tx) {
            self::touchAccount($tx->account_id);
        });
    }

    private static function touchAccount(?string $accountId): void
    {
        if ($accountId === null) {
            return;
        }

        DB::transaction(function () use ($accountId) {
            $account = Account::withoutShopScope()->where('id', $accountId)->lockForUpdate()->first();
            if ($account !== null) {
                $account->touchBalance();
            }
        });
    }

    /**
     * Guarantees the Transaction row's own write and the balance effect
     * it causes (via the created/updated/deleted events above) are
     * atomic, even if a caller forgot to wrap its service logic in its
     * own DB::transaction(). Without this, a rejected balance change
     * (e.g. the non-negative-balance guard throwing) would leave an
     * orphan transaction row behind: the created/deleted event's
     * touchAccount() call opens its own transaction and rolls back only
     * the account-side update, but the row's own INSERT/UPDATE/DELETE
     * that fired the event would already have executed outside of that
     * scope and could not be undone by a later throw. Wrapping save()/
     * delete() here makes every Transaction write and its consequential
     * account recompute one atomic unit by construction; a transaction
     * already open elsewhere (the normal case -- every service wraps its
     * business logic in DB::transaction()) just nests as a savepoint.
     */
    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }
}
