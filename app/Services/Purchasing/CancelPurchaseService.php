<?php

namespace App\Services\Purchasing;

use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\SupplierPurchaseBalance;
use App\Models\Transaction;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC cancel_purchase(_purchase_id
 * uuid), pulled live from Supabase on 2026-12-16 (see
 * .schema_raw/functions/cancel_purchase.sql).
 *
 * Deletes everything the purchase created: supplier payments (and their
 * transactions), stock movements, stock items, and purchase line items;
 * rolls back the supplier's purchase/paid totals; marks the purchase
 * cancelled; and writes an audit log row.
 *
 * Deliberately omits the original's manual
 * `PERFORM update_account_balance(v_pay.account_id, -v_pay.amount)` call
 * that preceded each supplier-payment transaction delete. That call is
 * provably redundant in the original system only because of a second
 * trigger layer on `accounts` (trg_accounts_derive_balance) that
 * recomputes current_balance from the ledger on every save, overriding
 * any manual delta -- see docs/schema-conversion-notes.md, "Account
 * balance: the real source of truth, and a false alarm resolved". This
 * Laravel port relies solely on deleting the Transaction row (which
 * fires SyncsAccountBalance -> DerivesAccountBalance, recomputing the
 * account correctly); porting the manual update literally here, with no
 * equivalent override trigger of its own, would double-apply it.
 *
 * Differences forced by the platform, not by choice:
 *  - `auth.uid()`/`current_shop_id()` -> the authenticated user's id and
 *    Authz::assertActiveShop(), passed in/resolved explicitly.
 *  - Postgres `FOR UPDATE` row locks -> Eloquent `lockForUpdate()`.
 */
class CancelPurchaseService
{
    /**
     * @throws AuthorizationException  not authenticated / not admin-or-super / cross-shop
     * @throws \RuntimeException       not found / already cancelled / items already sold or returned
     */
    public function run(?string $uid, string $purchaseId): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            throw new AuthorizationException('Only Shop Admin or Super Admin can cancel purchases');
        }

        return DB::transaction(function () use ($uid, $shopId, $purchaseId) {
            $purchase = Purchase::withoutShopScope()->where('id', $purchaseId)->lockForUpdate()->first();

            if (! $purchase) {
                throw new \RuntimeException('Purchase not found');
            }

            if ($purchase->shop_id !== $shopId && ! Authz::isSuperAdmin($uid)) {
                throw new AuthorizationException('Purchase belongs to a different shop');
            }

            if ($purchase->status === 'cancelled') {
                throw new \RuntimeException('Purchase already cancelled');
            }

            $blocked = StockItem::withoutShopScope()
                ->where('purchase_id', $purchaseId)
                ->where('status', '<>', 'in_stock')
                ->count();

            if ($blocked > 0) {
                throw new \RuntimeException(
                    "Cannot cancel: {$blocked} item(s) from this purchase have already been sold, returned or moved to another shop."
                );
            }

            $reversedPayments = 0;

            $payments = \App\Models\SupplierPayment::withoutShopScope()
                ->where('purchase_id', $purchaseId)
                ->get(['id', 'account_id', 'amount']);

            foreach ($payments as $payment) {
                Transaction::withoutShopScope()
                    ->where('reference_type', 'supplier_payment')
                    ->where('reference_id', $payment->id)
                    ->get()
                    ->each(fn (Transaction $tx) => $tx->delete());

                $reversedPayments++;
            }

            \App\Models\SupplierPayment::withoutShopScope()->where('purchase_id', $purchaseId)->delete();

            // Money paid while creating/editing the invoice is posted with
            // reference_type 'purchase' / 'purchase_edit'. The original RPC left it in the
            // ledger, so cancelling never returned it to the account.
            Transaction::withoutShopScope()
                ->whereIn('reference_type', ['purchase', 'purchase_edit'])
                ->where('reference_id', $purchaseId)
                ->where('status', 'active')
                ->get()
                ->each(fn (Transaction $tx) => $tx->update([
                    'status' => 'voided',
                    'void_reason' => 'Purchase cancelled',
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]));

            StockMovement::withoutShopScope()
                ->where('reference_type', 'purchase')
                ->where('reference_id', $purchaseId)
                ->delete();

            $deletedStockItems = StockItem::withoutShopScope()->where('purchase_id', $purchaseId)->count();
            StockItem::withoutShopScope()->where('purchase_id', $purchaseId)->delete();

            $deletedPurchaseItems = PurchaseItem::withoutShopScope()->where('purchase_id', $purchaseId)->count();
            PurchaseItem::withoutShopScope()->where('purchase_id', $purchaseId)->delete();

            // SupplierPurchaseBalance has a composite (shop_id, supplier_id)
            // primary key, not a single `id` -- Eloquent model instances
            // can't address that, so this reads-then-writes via the query
            // builder directly (still under a row lock) rather than
            // loading a model and calling ->update() on it.
            $balanceQuery = SupplierPurchaseBalance::withoutShopScope()
                ->where('shop_id', $shopId)
                ->where('supplier_id', $purchase->supplier_id);

            $balance = $balanceQuery->clone()->lockForUpdate()->first();

            if ($balance) {
                $balanceQuery->update([
                    'purchase_total' => max((float) $balance->purchase_total - (float) $purchase->total_amount, 0),
                    'paid_amount' => max((float) $balance->paid_amount - (float) $purchase->paid_amount, 0),
                    'updated_at' => now(),
                ]);
            }

            $purchase->update(['status' => 'cancelled']);

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'cancel',
                'entity_type' => 'purchase',
                'entity_id' => $purchaseId,
                'details' => [
                    'invoice_no' => $purchase->invoice_no,
                    'total_amount' => (float) $purchase->total_amount,
                    'reversed' => [
                        'supplier_payments' => $reversedPayments,
                        'stock_items' => $deletedStockItems,
                        'purchase_items' => $deletedPurchaseItems,
                    ],
                ],
            ]);

            return [
                'purchase_id' => $purchaseId,
                'reversed' => [
                    'supplier_payments' => $reversedPayments,
                    'stock_items' => $deletedStockItems,
                    'purchase_items' => $deletedPurchaseItems,
                ],
            ];
        });
    }
}
