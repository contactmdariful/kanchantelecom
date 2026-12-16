<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * collect_sale_due(_sale_id uuid, _amount numeric, _account_id uuid, _note text)
 * (see .schema_raw/functions/due_collection_rpcs.sql for the original source,
 * pulled live from Supabase on 2026-12-16). Records a due payment against a
 * single sale: updates the sale/due balances, inserts the due_collection
 * row, and posts the credit transaction.
 */
class CollectSaleDueService
{
    /**
     * @throws AuthorizationException  not authenticated
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(?string $uid, string $saleId, float $amount, string $accountId, ?string $note = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than zero');
        }

        return DB::transaction(function () use ($uid, $shopId, $saleId, $amount, $accountId, $note) {
            $sale = Sale::where('id', $saleId)->where('shop_id', $shopId)->lockForUpdate()->first();

            if (! $sale) {
                throw new \RuntimeException('Sale not found');
            }

            if ($sale->customer_id) {
                Customer::where('id', $sale->customer_id)->lockForUpdate()->first();
            }

            if (! Account::where('id', $accountId)->where('shop_id', $shopId)->exists()) {
                throw new \RuntimeException('Invalid account');
            }

            if (! in_array($sale->status, ['confirmed', 'partially_returned', 'returned'], true)) {
                throw new \RuntimeException('Cannot collect due on a cancelled or draft sale');
            }

            if ((float) $sale->due_amount < $amount) {
                throw new \RuntimeException('Collection amount exceeds remaining due');
            }

            $due = Due::where('sale_id', $saleId)
                ->where('shop_id', $shopId)
                ->where('customer_id', $sale->customer_id)
                ->lockForUpdate()
                ->first();

            if (! $due || ! in_array($due->status, ['pending', 'partial'], true)) {
                throw new \RuntimeException('No collectible due record for this sale');
            }

            if ($amount > (float) $due->remaining_amount) {
                throw new \RuntimeException('Collection exceeds remaining due record');
            }

            $newPaid = (float) $sale->paid_amount + $amount;
            $newDue = (float) $sale->due_amount - $amount;

            $sale->update(['paid_amount' => $newPaid, 'due_amount' => $newDue]);

            $newRemaining = max(0, (float) $due->remaining_amount - $amount);
            $due->update([
                'paid_amount' => (float) $due->paid_amount + $amount,
                'remaining_amount' => $newRemaining,
                'status' => $newRemaining <= 0 ? 'paid' : 'partial',
            ]);

            DueCollection::create([
                'shop_id' => $shopId,
                'due_id' => $due->id,
                'amount' => $amount,
                'account_id' => $accountId,
                'note' => $note,
                'created_by' => $uid,
                'date' => BdDate::today(),
            ]);

            $ref = $sale->business_invoice_no ?: $sale->invoice_no;

            // Account balance is kept in sync automatically by Transaction's
            // SyncsAccountBalance trait (port of the Postgres
            // trg_transactions_balance_sync trigger) -- no manual balance
            // update here.
            Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $accountId,
                'type' => 'credit',
                'amount' => $amount,
                'reference_type' => 'due_collection',
                'reference_id' => $due->id,
                'description' => 'Due collection: '.$ref,
                'date' => BdDate::today(),
                'created_by' => $uid,
            ]);

            return ['success' => true, 'new_due' => $newDue];
        });
    }
}
