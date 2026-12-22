<?php

namespace App\Services\Inventory;

use App\Models\InventoryLedger;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC inv_record_movement(...).
 * Postgres actually has TWO overloads of this function (confirmed via
 * pg_get_functiondef on 2026-12-16):
 *
 *  - The RICHER overload (11 named params ending ..._notes,
 *    _stock_item_id, _variant_id, _batch_id, _serial_id) ALSO writes a
 *    row to `inventory_movements` for backward compatibility, and that
 *    table's `reference_id` column is NOT NULL -- this overload is the
 *    one sale/purchase/return code calls, always with a real
 *    reference_id. Ported as recordMovement() below.
 *  - The SIMPLER overload (..., _reference_type, _reference_id,
 *    _batch_id, _serial_id, _notes) only writes to `inventory_ledger`
 *    (whose `reference_id` IS nullable) and never touches
 *    `inventory_movements` at all. This is the one inv_adjust_stock and
 *    inv_set_opening_stock actually call, always with a NULL
 *    reference_id. Ported as recordLedgerMovement() below.
 *
 * Conflating the two (e.g. by just making recordMovement()'s
 * referenceId nullable) would silently violate inventory_movements'
 * NOT NULL constraint the moment a caller of the simpler overload
 * passed null through -- caught during inv_adjust_stock's own port,
 * before it ever shipped.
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
        return DB::transaction(function () use (
            $uid, $shopId, $productId, $txnType, $quantityIn, $quantityOut, $unitCost,
            $referenceType, $referenceId, $notes, $stockItemId, $variantId, $batchId, $serialId
        ) {
            [$ledger, $product] = $this->insertLedgerRow(
                $uid, $shopId, $productId, $txnType, $quantityIn, $quantityOut,
                $unitCost, $referenceType, $referenceId, $notes, $batchId, $serialId,
                $stockItemId !== null,
            );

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

    /**
     * Port of inv_record_movement's SIMPLER overload: ledger-only, no
     * inventory_movements row, reference_id genuinely nullable. Used by
     * inv_adjust_stock and inv_set_opening_stock.
     *
     * @throws \RuntimeException  "insufficient stock" / "product not found" / "not authenticated"
     */
    public function recordLedgerMovement(
        ?string $uid,
        string $shopId,
        string $productId,
        string $txnType,
        float $quantityIn,
        float $quantityOut,
        float $unitCost,
        string $referenceType,
        ?string $referenceId = null,
        ?string $notes = null,
        ?string $batchId = null,
        ?string $serialId = null,
    ): string {
        return DB::transaction(function () use (
            $uid, $shopId, $productId, $txnType, $quantityIn, $quantityOut,
            $unitCost, $referenceType, $referenceId, $notes, $batchId, $serialId
        ) {
            [$ledger] = $this->insertLedgerRow(
                $uid, $shopId, $productId, $txnType, $quantityIn, $quantityOut,
                $unitCost, $referenceType, $referenceId, $notes, $batchId, $serialId,
            );

            return $ledger->id;
        });
    }

    /**
     * @return array{0: InventoryLedger, 1: Product}
     */
    private function insertLedgerRow(
        ?string $uid,
        string $shopId,
        string $productId,
        string $txnType,
        float $quantityIn,
        float $quantityOut,
        float $unitCost,
        string $referenceType,
        ?string $referenceId,
        ?string $notes,
        ?string $batchId,
        ?string $serialId,
        bool $unitAlreadyValidated = false,
    ): array {
        if (! $uid) {
            throw new \RuntimeException('not authenticated');
        }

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

        // Unlike Postgres (where a stock_items trigger fed this ledger), units
        // added directly by the app have no ledger row, so the running
        // balance alone would reject real stock. A specific unit has already
        // been checked by the caller; otherwise count the physical units too.
        if ($quantityOut > 0 && $newBalance < 0 && ! $product->allow_negative_stock && ! $unitAlreadyValidated
            && \App\Models\StockItem::where('shop_id', $shopId)->where('product_id', $productId)->where('status', 'in_stock')->count() < $quantityOut) {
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

        return [$ledger, $product];
    }
}
