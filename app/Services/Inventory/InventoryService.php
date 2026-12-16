<?php

namespace App\Services\Inventory;

use App\Models\InventoryLedger;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC inv_record_movement(...), the
 * richer of its two overloaded signatures (the one that also writes to
 * inventory_movements for backward compatibility -- see
 * .schema_raw/functions/cancel_sale.sql for the original source, pulled
 * live from Supabase on 2026-12-16).
 *
 * Differences forced by the platform, not by choice:
 *  - `auth.uid()` -> the authenticated user's id, passed in explicitly.
 *  - Postgres `SELECT ... FOR SHARE` / `FOR UPDATE` on products ->
 *    Eloquent `lockForUpdate()` (MySQL has no bare FOR SHARE via the query
 *    builder; FOR UPDATE is a safe superset for this single-row guard
 *    against concurrent balance recomputation).
 */
class InventoryService
{
    /**
     * @throws \RuntimeException  "insufficient stock" / "product not found" / "not authenticated"
     */
    public function recordMovement(
        ?string $uid,
        string $shopId,
        string $productId,
        string $txnType,
        float $quantityIn,
        float $quantityOut,
        float $unitCost,
        string $referenceType,
        string $referenceId,
        ?string $notes = null,
        ?string $stockItemId = null,
        ?string $variantId = null,
        ?string $batchId = null,
        ?string $serialId = null,
    ): string {
        if (! $uid) {
            throw new \RuntimeException('not authenticated');
        }

        return DB::transaction(function () use (
            $uid, $shopId, $productId, $txnType, $quantityIn, $quantityOut, $unitCost,
            $referenceType, $referenceId, $notes, $stockItemId, $variantId, $batchId, $serialId
        ) {
            $product = Product::where('id', $productId)->lockForUpdate()->first();

            if (! $product) {
                throw new \RuntimeException('product not found');
            }

            $prev = (float) (InventoryLedger::where('shop_id', $shopId)
                ->where('product_id', $productId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->value('running_balance') ?? 0);

            $newBalance = $prev + $quantityIn - $quantityOut;

            if ($quantityOut > 0 && $newBalance < 0 && ! $product->allow_negative_stock) {
                throw new \RuntimeException("insufficient stock (balance {$prev}, requested out {$quantityOut})");
            }

            $ledger = InventoryLedger::create([
                'shop_id' => $shopId,
                'product_id' => $productId,
                'batch_id' => $batchId,
                'serial_id' => $serialId,
                'txn_type' => $txnType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'quantity_in' => $quantityIn,
                'quantity_out' => $quantityOut,
                'running_balance' => $newBalance,
                'unit_cost' => $unitCost,
                'total_cost' => $unitCost * ($quantityIn + $quantityOut),
                'notes' => $notes,
                'created_by' => $uid,
            ]);

            InventoryMovement::create([
                'shop_id' => $shopId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'stock_item_id' => $stockItemId,
                'type' => $quantityIn > 0 ? 'in' : 'out',
                'quantity' => (int) ($quantityIn + $quantityOut),
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $notes,
                'created_by' => $uid,
            ]);

            return $ledger->id;
        });
    }
}
