<?php

namespace App\Models\Concerns;

use App\Models\Account;

/**
 * Faithful Laravel port of the Postgres trigger trg_transactions_balance_sync
 * (AFTER INSERT OR UPDATE OR DELETE ON transactions, function
 * sync_account_balance() -- see .schema_raw/functions/due_collection_rpcs.sql
 * for the original source, pulled live from Supabase on 2026-12-16).
 *
 * This is the ONLY place that should ever touch accounts.current_balance.
 * No service may increment/decrement it directly -- in the original system
 * every single balance change, including voiding or un-voiding a
 * transaction, changing its account, or deleting it, flowed through this
 * one trigger. Porting it once here and applying it to the Transaction
 * model keeps every current and future service correct by construction,
 * exactly like the original.
 *
 * Impact of a transaction row = +amount if (status == 'active' && type ==
 * 'credit'), -amount if (status == 'active' && type == 'debit'), else 0.
 * On insert: apply the new impact. On update: reverse the old impact (on
 * the old account, if it changed) and apply the new impact (on the
 * current account). On delete: reverse the old impact.
 */
trait SyncsAccountBalance
{
    public static function bootSyncsAccountBalance(): void
    {
        static::created(function ($tx) {
            // $tx->status may still be null in memory if a caller relied on
            // the column's DB default ('active') instead of setting it
            // explicitly -- MySQL applies the default at insert time, but
            // Eloquent doesn't read it back into the in-memory model.
            // Postgres' BEFORE-trigger-resolved NEW.status would already be
            // 'active' here, so match that by treating null the same way.
            $impact = self::balanceImpact($tx->status ?? 'active', $tx->type, (float) $tx->amount);

            if ($impact !== 0.0) {
                Account::where('id', $tx->account_id)->increment('current_balance', $impact);
            }
        });

        static::updating(function ($tx) {
            $oldImpact = self::balanceImpact(
                $tx->getOriginal('status'),
                $tx->getOriginal('type'),
                (float) $tx->getOriginal('amount'),
            );
            $newImpact = self::balanceImpact($tx->status, $tx->type, (float) $tx->amount);

            $oldAccountId = $tx->getOriginal('account_id');
            $newAccountId = $tx->account_id;

            if ($oldAccountId !== $newAccountId) {
                if ($oldImpact !== 0.0) {
                    Account::where('id', $oldAccountId)->decrement('current_balance', $oldImpact);
                }
                if ($newImpact !== 0.0) {
                    Account::where('id', $newAccountId)->increment('current_balance', $newImpact);
                }
            } else {
                $delta = $newImpact - $oldImpact;
                if ($delta !== 0.0) {
                    Account::where('id', $newAccountId)->increment('current_balance', $delta);
                }
            }
        });

        static::deleted(function ($tx) {
            $impact = self::balanceImpact($tx->status, $tx->type, (float) $tx->amount);

            if ($impact !== 0.0) {
                Account::where('id', $tx->account_id)->decrement('current_balance', $impact);
            }
        });
    }

    private static function balanceImpact(?string $status, ?string $type, float $amount): float
    {
        if ($status !== 'active') {
            return 0.0;
        }

        return $type === 'credit' ? $amount : -$amount;
    }
}
