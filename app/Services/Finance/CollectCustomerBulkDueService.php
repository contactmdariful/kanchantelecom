<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * collect_customer_bulk_due(_customer_id uuid, _amount numeric, _account_id
 * uuid, _note text) (see .schema_raw/functions/due_collection_rpcs.sql for
 * the original source, pulled live from Supabase on 2026-12-16). Applies a
 * single bulk payment across a customer's outstanding dues, oldest first,
 * then any leftover against their carried-over opening balance.
 */
class CollectCustomerBulkDueService
{
    /**
     * @throws AuthorizationException  not authenticated
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(?string $uid, string $customerId, float $amount, string $accountId, ?string $note = null): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if ($amount <= 0) {
            throw new \RuntimeException('Amount must be greater than 0');
        }

        return DB::transaction(function () use ($uid, $shopId, $customerId, $amount, $accountId, $note) {
            if (! Account::where('id', $accountId)->where('shop_id', $shopId)->exists()) {
                throw new \RuntimeException('Invalid account');
            }

            $customer = Customer::where('id', $customerId)->where('shop_id', $shopId)->lockForUpdate()->first();

            if (! $customer) {
                throw new \RuntimeException('Customer not found in the active shop');
            }

            $remainingPayment = $amount;
            $invoiceApplied = 0.0;
            $openingApplied = 0.0;

            $dues = Due::where('customer_id', $customerId)
                ->where('shop_id', $shopId)
                ->where('remaining_amount', '>', 0)
                ->whereIn('status', ['pending', 'partial'])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            foreach ($dues as $due) {
                if ($remainingPayment <= 0) {
                    break;
                }

                $sale = Sale::where('id', $due->sale_id)
                    ->where('shop_id', $shopId)
                    ->where('customer_id', $customerId)
                    ->lockForUpdate()
                    ->first();

                if (! $sale || (float) $sale->due_amount <= 0 || ! in_array($sale->status, ['confirmed', 'partially_returned', 'returned'], true)) {
                    continue;
                }

                $dueCap = min((float) $due->remaining_amount, (float) $sale->due_amount);
                $applied = min($remainingPayment, $dueCap);

                if ($applied <= 0) {
                    continue;
                }

                DueCollection::create([
                    'shop_id' => $shopId,
                    'due_id' => $due->id,
                    'amount' => $applied,
                    'account_id' => $accountId,
                    'note' => $note ?? 'Bulk payment allocation',
                    'created_by' => $uid,
                    'date' => \App\Services\BdDate::today(),
                ]);

                $newRemaining = (float) $due->remaining_amount - $applied;
                $due->update([
                    'paid_amount' => (float) $due->paid_amount + $applied,
                    'remaining_amount' => $newRemaining,
                    'status' => $newRemaining <= 0 ? 'paid' : 'partial',
                ]);

                $sale->update([
                    'paid_amount' => (float) $sale->paid_amount + $applied,
                    'due_amount' => max(0, (float) $sale->due_amount - $applied),
                ]);

                $remainingPayment -= $applied;
                $invoiceApplied += $applied;
            }

            $opening = (float) ($customer->opening_balance ?? 0);
            if ($remainingPayment > 0 && $opening > 0) {
                $openingApplied = min($remainingPayment, $opening);
                $customer->update([
                    'opening_balance' => max(0, $opening - $openingApplied),
                    'updated_at' => now(),
                ]);
                $remainingPayment -= $openingApplied;
            }

            $totalApplied = $invoiceApplied + $openingApplied;

            if ($totalApplied <= 0) {
                throw new \RuntimeException('This customer has no outstanding due to settle');
            }

            // Account balance is kept in sync automatically by Transaction's
            // SyncsAccountBalance trait (port of the Postgres
            // trg_transactions_balance_sync trigger) -- no manual balance
            // update here.
            $transaction = Transaction::create([
                'shop_id' => $shopId,
                'account_id' => $accountId,
                'type' => 'credit',
                'amount' => $totalApplied,
                'reference_type' => 'customer_bulk_payment',
                'reference_id' => $customerId,
                'description' => $note ?? ('Due payment from '.($customer->name ?: 'Customer')),
                // Original schema default for transactions.date is bd_today()
                // (Asia/Dhaka calendar day) -- use the same explicit helper
                // every other write path in this codebase uses for this
                // column, instead of now()->toDateString() (which happens to
                // agree with it only because APP_TIMEZONE is already set to
                // Asia/Dhaka in production; this keeps the code correct even
                // if that config ever changes, and matches due_collections'
                // date a few lines above in this same method).
                'date' => \App\Services\BdDate::today(),
                'created_by' => $uid,
            ]);

            return [
                'success' => true,
                'applied_to_invoices' => $invoiceApplied,
                'applied_to_opening' => $openingApplied,
                'total_applied' => $totalApplied,
                'remaining_payment' => $remainingPayment,
                'transaction_id' => $transaction->id,
            ];
        });
    }
}
