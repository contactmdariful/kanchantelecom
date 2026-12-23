<?php

namespace App\Services\Sales;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Due;
use App\Models\DueCollection;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemStockAllocation;
use App\Models\StockItem;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\Finance\DueCollectionReversalService;
use App\Services\Inventory\InventoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC cancel_sale(_sale_id uuid)
 * (see .schema_raw/functions/cancel_sale.sql for the original, pulled live
 * from Supabase on 2026-12-16). Voids the sale's payment transactions,
 * reverses any due collections made against it, restores sold stock back
 * to in_stock, deletes the stock allocations, marks the sale cancelled,
 * and writes an audit log row -- in that exact order.
 *
 * Differences forced by the platform, not by choice:
 *  - `auth.uid()`/`current_shop_id()` -> the authenticated user's id and
 *    Authz::assertActiveShop(), passed in/resolved explicitly.
 *  - Postgres `FOR UPDATE` row locks -> Eloquent `lockForUpdate()`.
 */
class CancelSaleService
{
    public function __construct(
        private InventoryService $inventory,
        private DueCollectionReversalService $dueReversal,
    ) {}

    /**
     * @throws AuthorizationException  not authenticated / not admin-or-super
     * @throws \RuntimeException       "Sale not found" / "Sale already cancelled"
     */
    public function run(?string $uid, string $saleId): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            throw new AuthorizationException('Only Shop Admin or Super Admin can cancel sales');
        }

        return DB::transaction(function () use ($uid, $shopId, $saleId) {
            $sale = Sale::where('id', $saleId)->where('shop_id', $shopId)->lockForUpdate()->first();

            if (! $sale) {
                throw new \RuntimeException('Sale not found');
            }
            if ($sale->status === 'cancelled') {
                throw new \RuntimeException('Sale already cancelled');
            }

            if (\Illuminate\Support\Facades\DB::table('warranty_claims')->where('sale_id', $saleId)
                ->whereIn('status', ['service_pending', 'sent_to_service', 'received_from_service'])->exists()) {
                throw new \RuntimeException('This invoice has an open warranty claim. Finish or cancel the claim first.');
            }

            if ($sale->customer_id) {
                Customer::where('id', $sale->customer_id)->lockForUpdate()->first();
            }

            // 1. Money taken at the counter (and change given back).
            Transaction::where('reference_id', $saleId)
                ->whereIn('reference_type', ['sale', 'sale_change'])
                ->where('status', 'active')
                ->get()
                ->each(fn (Transaction $tx) => $tx->update([
                    'status' => 'voided',
                    'void_reason' => 'Sale cancelled',
                    'voided_by' => $uid,
                    'voided_at' => now(),
                ]));

            // 2. Money collected later against this invoice's due.
            $reversedCollections = 0;
            $reversedAmount = 0.0;

            $due = Due::where('sale_id', $saleId)->where('shop_id', $shopId)->first();
            $invoiceNo = $sale->business_invoice_no ?: $sale->invoice_no;

            if ($due) {
                $collections = DueCollection::where('due_id', $due->id)
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

                foreach ($collections as $collection) {
                    $this->dueReversal->reverse($uid, $collection->id, "Sale cancelled: {$invoiceNo}");
                    $reversedCollections++;
                    $reversedAmount += (float) $collection->amount;
                }
            }

            // 3. Stock back on the shelf.
            $items = SaleItem::where('sale_id', $saleId)->get();

            foreach ($items as $item) {
                $restored = 0;

                $allocations = SaleItemStockAllocation::where('sale_item_id', $item->id)->get();

                foreach ($allocations as $allocation) {
                    StockItem::where('id', $allocation->stock_item_id)
                        ->where('status', 'sold')
                        ->update(['status' => 'in_stock', 'sale_id' => null]);

                    $this->inventory->recordMovement(
                        $uid, $shopId, $item->product_id, 'stock_adjustment',
                        1, 0, (float) $item->unit_cost, 'sale_cancel', $saleId,
                        'Sale cancelled', $allocation->stock_item_id,
                    );
                    $restored++;
                }

                if ($restored === 0 && $item->stock_item_id) {
                    StockItem::where('id', $item->stock_item_id)->update(['status' => 'in_stock']);

                    $this->inventory->recordMovement(
                        $uid, $shopId, $item->product_id, 'stock_adjustment',
                        (float) $item->quantity, 0, (float) $item->unit_cost, 'sale_cancel', $saleId,
                        'Sale cancelled', $item->stock_item_id,
                    );
                }
            }

            SaleItemStockAllocation::where('sale_id', $saleId)->delete();

            $sale->update(['status' => 'cancelled']);

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'cancel_sale',
                'entity_type' => 'sale',
                'entity_id' => $saleId,
                'details' => [
                    'invoice_no' => $invoiceNo,
                    'total' => (float) $sale->total_amount,
                    'paid' => (float) $sale->paid_amount,
                    'reversed_collections' => $reversedCollections,
                    'reversed_collection_amount' => $reversedAmount,
                ],
            ]);

            return [
                'status' => 'cancelled',
                'sale_id' => $saleId,
                'reversed_collections' => $reversedCollections,
                'reversed_collection_amount' => $reversedAmount,
            ];
        });
    }
}
