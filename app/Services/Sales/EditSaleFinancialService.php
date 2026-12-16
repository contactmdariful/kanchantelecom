<?php

namespace App\Services\Sales;

use App\Models\Account;
use App\Models\AuditLog;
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
 * edit_sale_financial(_sale_id, _customer_id, _discount_amount,
 * _paid_amount, _sale_type, _payment_account_id, _notes, _edit_reason,
 * _subtotal) -- both overloads collapse to one method here, with
 * $subtotal defaulting to null exactly like the 8-arg overload forwarding
 * to the 9-arg one (see .schema_raw/functions/due_collection_rpcs.sql for
 * the original source, pulled live from Supabase on 2026-12-16). Edits the
 * financial fields of a confirmed sale: optionally replaces the subtotal/
 * discount/customer, and optionally replaces the payment entirely (voiding
 * the old sale/sale_change transactions and posting a new one for the
 * amount paid beyond what due collections already covered).
 */
class EditSaleFinancialService
{
    /**
     * @throws AuthorizationException  not authenticated / not a manager
     * @throws \RuntimeException       business-rule violations (maps to 422)
     */
    public function run(
        ?string $uid,
        string $saleId,
        ?string $customerId,
        float $discountAmount,
        ?float $paidAmount,
        string $saleType,
        ?string $paymentAccountId,
        ?string $notes,
        ?string $editReason,
        ?float $subtotal = null,
    ): array {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('Only Shop Admin or Manager can edit sales');
        }

        return DB::transaction(function () use (
            $uid, $shopId, $saleId, $customerId, $discountAmount, $paidAmount,
            $saleType, $paymentAccountId, $notes, $editReason, $subtotal
        ) {
            $old = Sale::where('id', $saleId)->where('shop_id', $shopId)->lockForUpdate()->first();

            if (! $old) {
                throw new \RuntimeException('Sale not found');
            }
            if (! in_array($old->status, ['confirmed', 'partially_returned'], true)) {
                throw new \RuntimeException("Only confirmed sales can be edited (this invoice is {$old->status})");
            }

            // Snapshot "before" values now -- Eloquent syncs getOriginal() to
            // the new attributes as soon as update() runs, so this must be
            // captured before any mutation below, not read back afterward.
            $before = [
                'subtotal' => (float) $old->subtotal,
                'discount' => (float) $old->discount_amount,
                'total' => (float) $old->total_amount,
                'paid' => (float) $old->paid_amount,
                'due' => (float) $old->due_amount,
                'customer_id' => $old->customer_id,
            ];

            $dueRow = Due::where('sale_id', $saleId)->where('shop_id', $shopId)->lockForUpdate()->first();
            $collected = $dueRow ? (float) DueCollection::where('due_id', $dueRow->id)->sum('amount') : 0.0;

            if ($customerId !== $old->customer_id && $collected > 0) {
                throw new \RuntimeException('Customer cannot be changed after due payments were collected on this invoice');
            }

            $newSubtotal = $subtotal ?? (float) $old->subtotal;
            $newDiscount = $discountAmount ?? 0.0;

            if ($newSubtotal < 0 || $newDiscount < 0) {
                throw new \RuntimeException('Amounts cannot be negative');
            }

            $newTotal = $newSubtotal - $newDiscount;

            if ($newTotal < 0) {
                throw new \RuntimeException('Discount cannot exceed the subtotal');
            }

            $customerPaid = $old->customer_paid;
            $change = $old->change_amount;
            $newPaid = $old->paid_amount;

            if ($paidAmount !== null) {
                if ($paidAmount < 0) {
                    throw new \RuntimeException('Paid cannot be negative');
                }
                if ($paidAmount < $collected) {
                    throw new \RuntimeException("Paid ({$paidAmount}) cannot be less than the due collections already received ({$collected}). Reverse those collections first.");
                }

                $counterPaid = $paidAmount - $collected;

                if ($counterPaid > 0 && ! $paymentAccountId) {
                    throw new \RuntimeException('Payment account required when paid > 0');
                }
                if ($counterPaid > 0 && ! Account::where('id', $paymentAccountId)->where('shop_id', $shopId)->exists()) {
                    throw new \RuntimeException('Payment account does not belong to this shop');
                }

                Transaction::where('reference_id', $saleId)
                    ->whereIn('reference_type', ['sale', 'sale_change'])
                    ->where('status', 'active')
                    ->get()
                    ->each(fn (Transaction $tx) => $tx->update([
                        'status' => 'voided',
                        'void_reason' => $editReason ?: 'Sale edit reversal',
                        'voided_at' => now(),
                        'voided_by' => $uid,
                    ]));

                if ($counterPaid > 0) {
                    // Account balance is kept in sync automatically by
                    // Transaction's SyncsAccountBalance trait.
                    Transaction::create([
                        'shop_id' => $shopId,
                        'account_id' => $paymentAccountId,
                        'type' => 'credit',
                        'amount' => $counterPaid,
                        'description' => 'Sale Edit Payment ('.($old->business_invoice_no ?: $old->invoice_no).')',
                        'reference_type' => 'sale',
                        'reference_id' => $saleId,
                        'date' => BdDate::today(),
                        'created_by' => $uid,
                    ]);
                }

                $newPaid = $paidAmount;
                $customerPaid = $paidAmount;
                $change = 0;
            }

            if ($newPaid > $newTotal + 0.01) {
                throw new \RuntimeException("New total ({$newTotal}) is lower than what the customer already paid ({$newPaid}). Refund the difference through Returns first.");
            }

            $newDue = max(0, $newTotal - $newPaid);

            $old->update([
                'customer_id' => $customerId,
                'subtotal' => $newSubtotal,
                'discount_amount' => $newDiscount,
                'total_amount' => $newTotal,
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
                'customer_paid' => $customerPaid,
                'change_amount' => $change,
                'sale_type' => $saleType !== '' ? $saleType : $old->sale_type,
                'notes' => $notes,
                'payment_account_id' => $paidAmount === null ? $old->payment_account_id : $paymentAccountId,
            ]);

            if ($dueRow) {
                $dueRow->update([
                    'customer_id' => $customerId,
                    'total_amount' => $newTotal,
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newDue,
                    'status' => $newDue <= 0 ? 'paid' : ($newPaid > 0 ? 'partial' : 'pending'),
                ]);
            } elseif ($newDue > 0 && $customerId) {
                Due::create([
                    'shop_id' => $shopId,
                    'customer_id' => $customerId,
                    'sale_id' => $saleId,
                    'total_amount' => $newTotal,
                    'paid_amount' => $newPaid,
                    'remaining_amount' => $newDue,
                    'status' => $newPaid > 0 ? 'partial' : 'pending',
                ]);
            }

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'edit_sale_financial',
                'entity_type' => 'sale',
                'entity_id' => $saleId,
                'details' => [
                    'reason' => $editReason,
                    'payments' => $paidAmount === null ? 'kept' : 'replaced',
                    'before' => $before,
                    'after' => [
                        'subtotal' => $newSubtotal,
                        'discount' => $newDiscount,
                        'total' => $newTotal,
                        'paid' => $newPaid,
                        'due' => $newDue,
                        'customer_id' => $customerId,
                    ],
                ],
            ]);

            return [
                'status' => 'success',
                'sale_id' => $saleId,
                'total_amount' => $newTotal,
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
            ];
        });
    }
}
