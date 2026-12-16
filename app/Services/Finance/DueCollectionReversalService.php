<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\BdDate;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * _reverse_due_collection_ledger(_collection_id uuid, _reason text, _date date)
 * (see .schema_raw/functions/cancel_sale.sql for the original source, pulled
 * live from Supabase on 2026-12-16). Used by cancel_sale (and, later,
 * reverse_due_collection) to undo the financial effect of a due payment:
 * voids the matching original due_collection transaction if it's still
 * active, otherwise posts a new debit reversal transaction. Idempotent --
 * calling it twice for the same collection is a no-op the second time.
 *
 * Differences forced by the platform, not by choice:
 *  - `auth.uid()` -> the authenticated user's id, passed in explicitly.
 *  - Postgres `FOR UPDATE OF dc` / the candidate-transaction `FOR UPDATE`
 *    -> Eloquent `lockForUpdate()`.
 */
class DueCollectionReversalService
{
    /**
     * @return array{mode: string, transaction_id?: string}
     *
     * @throws \RuntimeException  "Payment not found" (ERRCODE P0002 in the original)
     */
    public function reverse(?string $uid, string $collectionId, ?string $reason, ?string $date = null): array
    {
        return DB::transaction(function () use ($uid, $collectionId, $reason, $date) {
            $collection = DueCollection::withoutShopScope()
                ->where('id', $collectionId)
                ->lockForUpdate()
                ->first();

            if (! $collection) {
                throw new \RuntimeException('Payment not found');
            }

            $due = Due::withoutShopScope()->where('id', $collection->due_id)->first();
            $sale = $due && $due->sale_id
                ? Sale::withoutShopScope()->where('id', $due->sale_id)->first()
                : null;
            $invoiceNo = $sale ? ($sale->business_invoice_no ?: $sale->invoice_no) : '';

            $alreadyReversed = Transaction::withoutShopScope()
                ->where('reference_type', 'due_collection_reversal')
                ->where('reference_id', $collectionId)
                ->where('status', 'active')
                ->exists();

            if ($alreadyReversed) {
                return ['mode' => 'already_reversed'];
            }

            $candidate = Transaction::withoutShopScope()
                ->where('reference_type', 'due_collection')
                ->where('reference_id', $collection->due_id)
                ->where('account_id', $collection->account_id)
                ->where('amount', $collection->amount)
                ->where('type', 'credit')
                ->where('status', 'active')
                ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, ?))', [$collection->created_at])
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($candidate) {
                $candidate->update([
                    'status' => 'voided',
                    'void_reason' => trim((string) $reason) !== '' ? $reason : 'Due collection reversed',
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]);

                return ['mode' => 'voided', 'transaction_id' => $candidate->id];
            }

            $reversal = Transaction::create([
                'shop_id' => $collection->shop_id,
                'account_id' => $collection->account_id,
                'type' => 'debit',
                'amount' => $collection->amount,
                'reference_type' => 'due_collection_reversal',
                'reference_id' => $collectionId,
                'description' => 'Due collection reversed: '.$invoiceNo,
                'date' => $date ?? BdDate::today(),
                'note' => trim((string) $reason) !== '' ? $reason : null,
                'created_by' => $uid,
            ]);

            return ['mode' => 'reversal_posted', 'transaction_id' => $reversal->id];
        });
    }
}
