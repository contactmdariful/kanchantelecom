<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of edit_cash_transaction(p_transaction_id, p_amount,
 * p_account_id, p_counter_account_id, p_date, p_note). Only manual and
 * linked Cash In / Cash Out entries can be edited here - any other
 * reference_type is refused and the caller is told to correct it from
 * its own module. Implemented, exactly like the original, as
 * "void the original leg(s), then post a brand new entry" rather than
 * an in-place update: delegates to the already-ported
 * VoidCashTransactionService (which itself enforces the active-shop/
 * hasAnyRole authorization - this service performs NO authorization
 * check of its own, matching the original's reliance on
 * void_cash_transaction/post_cash_transaction for that) and
 * PostCashTransactionService.
 *
 * After posting the replacement, marks the NEW transaction row(s) -
 * never the original, now-voided one - with edited_at/edit_count++,
 * exactly like the original's OR'd WHERE clause: a single new
 * transaction_id for an unlinked entry, or both legs sharing the new
 * reference_id for a linked (counter-account) entry.
 */
class EditCashTransactionService
{
    public function run(
        ?string $uid,
        string $transactionId,
        float $amount,
        string $accountId,
        ?string $counterAccountId,
        ?string $date,
        ?string $note
    ): array {
        $tx = Transaction::withoutShopScope()->where('id', $transactionId)->first();
        if (! $tx) {
            abort(422, 'Transaction not found');
        }

        $refType = $tx->reference_type ?? 'manual';
        if (! in_array($refType, ['manual', 'cash_in_linked', 'cash_out_linked'], true)) {
            abort(422, "Only manual and linked Cash In / Cash Out entries can be edited here. Correct {$refType} entries from their own module.");
        }

        $kind = $tx->type === 'credit' ? 'cash_in' : 'cash_out';

        return DB::transaction(function () use ($uid, $transactionId, $tx, $kind, $accountId, $amount, $counterAccountId, $date, $note) {
            app(VoidCashTransactionService::class)->run($uid, $transactionId, 'Edited / replaced');

            $result = app(PostCashTransactionService::class)->run($uid, [
                'kind' => $kind,
                'account_id' => $accountId,
                'amount' => $amount,
                'counter_account_id' => $counterAccountId,
                'date' => $date ?? ($tx->date instanceof \DateTimeInterface ? $tx->date->format('Y-m-d') : $tx->date),
                'note' => $note,
            ]);

            if (! empty($result['transaction_id'])) {
                Transaction::withoutShopScope()->where('id', $result['transaction_id'])
                    ->update(['edited_at' => now(), 'edit_count' => DB::raw('edit_count + 1')]);
            } elseif (! empty($result['reference_id'])) {
                Transaction::withoutShopScope()->where('reference_id', $result['reference_id'])
                    ->update(['edited_at' => now(), 'edit_count' => DB::raw('edit_count + 1')]);
            }

            AuditLog::create([
                'shop_id' => $tx->shop_id,
                'user_id' => $uid,
                'action' => 'edit_transaction',
                'entity_type' => 'transaction',
                'entity_id' => $transactionId,
                'details' => [
                    'amount_before' => (float) $tx->amount,
                    'amount_after' => $amount,
                    'date_before' => $tx->date instanceof \DateTimeInterface ? $tx->date->format('Y-m-d') : $tx->date,
                    'date_after' => $date ?? ($tx->date instanceof \DateTimeInterface ? $tx->date->format('Y-m-d') : $tx->date),
                    'account_before' => $tx->account_id,
                    'account_after' => $accountId,
                    'result' => $result,
                ],
            ]);

            return $result;
        });
    }
}
