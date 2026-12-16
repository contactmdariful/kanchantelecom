<?php

namespace App\Services\Purchasing;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Models\SupplierPurchaseBalance;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * edit_purchase(_purchase_id, _invoice_no, _date, _paid_amount, _notes,
 * _memo_url, _supplier_id), pulled live from Supabase on 2026-12-16 (see
 * .schema_raw/functions/edit_purchase.sql).
 *
 * Edits a purchase's invoice/date/supplier/notes/memo and, when the paid
 * amount changes, posts the delta against the purchase's payment account
 * (a new `purchase_edit` transaction, plus a `supplier_payments` row when
 * the delta increases payment) and keeps the supplier's aggregate
 * purchase/paid totals in sync.
 *
 * Deliberately omits the original's manual
 * `UPDATE accounts SET current_balance = current_balance - v_delta`
 * alongside the `transactions` insert for the same reason as
 * CancelPurchaseService -- see docs/schema-conversion-notes.md, "Account
 * balance: the real source of truth, and a false alarm resolved". The
 * up-front `insufficient_account_balance` pre-check against the
 * *current* balance (before any mutation) IS kept, exactly as the
 * original does it, so the error is raised before anything is touched --
 * not just caught after the fact by DerivesAccountBalance's own guard.
 *
 * Differences forced by the platform, not by choice:
 *  - `auth.uid()`/`current_shop_id()` -> the authenticated user's id and
 *    Authz::assertActiveShop(), passed in/resolved explicitly.
 *  - Postgres `FOR UPDATE` row locks -> Eloquent `lockForUpdate()`.
 */
class EditPurchaseService
{
    /**
     * @throws AuthorizationException  not authenticated / not admin-or-super / cross-shop
     * @throws \RuntimeException       not found / cancelled / validation / insufficient balance
     */
    public function run(
        ?string $uid,
        string $purchaseId,
        ?string $invoiceNo = null,
        ?string $date = null,
        ?float $paidAmount = null,
        ?string $notes = null,
        ?string $memoUrl = null,
        ?string $supplierId = null,
    ): array {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            throw new AuthorizationException('Only Shop Admin or Super Admin can edit purchases');
        }

        return DB::transaction(function () use (
            $uid, $shopId, $purchaseId, $invoiceNo, $date, $paidAmount, $notes, $memoUrl, $supplierId,
        ) {
            $purchase = Purchase::withoutShopScope()->where('id', $purchaseId)->lockForUpdate()->first();

            if (! $purchase) {
                throw new \RuntimeException('Purchase not found');
            }

            if ($purchase->shop_id !== $shopId && ! Authz::isSuperAdmin($uid)) {
                throw new AuthorizationException('Purchase belongs to a different shop');
            }

            if ($purchase->status === 'cancelled') {
                throw new \RuntimeException('Cannot edit a cancelled purchase');
            }

            $locked = in_array($purchase->status, ['confirmed', 'received'], true);

            $oldPaid = (float) $purchase->paid_amount;
            $totalAmount = (float) $purchase->total_amount;

            $newPaid = $paidAmount ?? $oldPaid;

            if ($newPaid < 0) {
                throw new \RuntimeException('Paid amount cannot be negative');
            }
            if ($newPaid > $totalAmount) {
                throw new \RuntimeException(sprintf('Paid amount cannot exceed total (%.2f)', $totalAmount));
            }

            $newDue = $totalAmount - $newPaid;
            $delta = $newPaid - $oldPaid;

            $newSupplierId = $locked ? $purchase->supplier_id : ($supplierId ?? $purchase->supplier_id);

            $account = null;

            if ($delta > 0) {
                $accountId = $purchase->payment_account_id;

                if ($accountId === null) {
                    throw new \RuntimeException(
                        'Cannot increase paid amount: this purchase has no payment account. '
                        .'Please cancel and re-enter the purchase with a payment account.'
                    );
                }

                $account = Account::withoutShopScope()
                    ->where('id', $accountId)
                    ->where('shop_id', $purchase->shop_id)
                    ->lockForUpdate()
                    ->first();

                if (! $account) {
                    throw new \RuntimeException('Payment account not found for this shop');
                }

                $acctBalance = (float) $account->current_balance;

                if ($acctBalance < $delta) {
                    throw new \RuntimeException(sprintf(
                        'insufficient_account_balance: account "%s" has only %.2f available, needs %.2f',
                        $account->name,
                        $acctBalance,
                        $delta,
                    ));
                }
            } elseif ($delta < 0 && $purchase->payment_account_id !== null) {
                // Lock for the credit-back too, matching the original's
                // lock-with-no-existence-check (a plain PERFORM ... FOR
                // UPDATE in Postgres, silently a no-op if not found).
                $account = Account::withoutShopScope()
                    ->where('id', $purchase->payment_account_id)
                    ->where('shop_id', $purchase->shop_id)
                    ->lockForUpdate()
                    ->first();
            }

            $oldSnapshot = [
                'invoice_no' => $purchase->invoice_no,
                'paid_amount' => $oldPaid,
                'due_amount' => (float) $purchase->due_amount,
                'date' => optional($purchase->date)->toDateString(),
            ];
            // Captured before save() -- Eloquent syncs getOriginal() to the
            // new value immediately once a save succeeds, so reading
            // getOriginal('supplier_id') afterward would see the NEW
            // supplier, not the one this edit is keying the aggregate
            // balance update to (see the long comment below on why that's
            // the original's own, deliberately-preserved, behavior).
            $oldSupplierId = $purchase->supplier_id;

            $purchase->invoice_no = $invoiceNo ?? $purchase->invoice_no;
            if (! $locked) {
                $purchase->date = $date ?? $purchase->date;
            }
            $purchase->supplier_id = $newSupplierId;
            $purchase->paid_amount = $newPaid;
            $purchase->due_amount = $newDue;
            $purchase->notes = $notes ?? $purchase->notes;

            if ($memoUrl !== null) {
                $purchase->memo_url = $memoUrl === '' ? null : $memoUrl;
            }

            $purchase->save();

            if ($delta !== 0.0) {
                // SupplierPurchaseBalance has a composite (shop_id,
                // supplier_id) primary key, not a single `id` -- see
                // CancelPurchaseService for why this goes through the
                // query builder rather than a loaded model instance.
                // Note: intentionally keyed on the purchase's ORIGINAL
                // supplier (purchase->supplier_id before this edit), even
                // if this same edit is also changing the supplier --
                // exactly matching the original SQL, which never
                // transfers the aggregate balance to the new supplier.
                $balanceQuery = SupplierPurchaseBalance::withoutShopScope()
                    ->where('shop_id', $purchase->shop_id)
                    ->where('supplier_id', $oldSupplierId);

                $updated = $balanceQuery->clone()->lockForUpdate()->update([
                    'paid_amount' => DB::raw('paid_amount + ('.(float) $delta.')'),
                    'updated_at' => now(),
                ]);

                if ($updated === 0) {
                    SupplierPurchaseBalance::withoutShopScope()->create([
                        'shop_id' => $purchase->shop_id,
                        'supplier_id' => $oldSupplierId,
                        'purchase_total' => $totalAmount,
                        'paid_amount' => $newPaid,
                    ]);
                }

                if ($purchase->payment_account_id !== null) {
                    Transaction::create([
                        'shop_id' => $purchase->shop_id,
                        'account_id' => $purchase->payment_account_id,
                        'type' => $delta > 0 ? 'debit' : 'credit',
                        'amount' => abs($delta),
                        'reference_type' => 'purchase_edit',
                        'reference_id' => $purchaseId,
                        'description' => $delta > 0
                            ? 'Additional payment on edited purchase '.($oldSnapshot['invoice_no'] ?? $purchaseId)
                            : 'Refund from edited purchase '.($oldSnapshot['invoice_no'] ?? $purchaseId),
                        'date' => BdDate::today(),
                    ]);

                    if ($delta > 0) {
                        SupplierPayment::create([
                            'shop_id' => $purchase->shop_id,
                            'purchase_id' => $purchaseId,
                            'supplier_id' => $oldSupplierId,
                            'account_id' => $purchase->payment_account_id,
                            'amount' => $delta,
                            'date' => BdDate::today(),
                            'note' => 'Additional payment via purchase edit',
                            'created_by' => $uid,
                        ]);
                    }
                }
            }

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'edit',
                'entity_type' => 'purchase',
                'entity_id' => $purchaseId,
                'details' => [
                    'old' => $oldSnapshot,
                    'new' => [
                        'invoice_no' => $purchase->invoice_no,
                        'paid_amount' => $newPaid,
                        'due_amount' => $newDue,
                        'date' => optional($purchase->date)->toDateString(),
                    ],
                    'paid_delta' => $delta,
                ],
            ]);

            return [
                'purchase_id' => $purchaseId,
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
                'paid_delta' => $delta,
            ];
        });
    }
}
