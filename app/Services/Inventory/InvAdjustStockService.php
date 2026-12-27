<?php

namespace App\Services\Inventory;

use App\Models\InventoryAdjustment;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * inv_adjust_stock(_shop_id, _product_id, _direction, _reason, _quantity,
 * _unit_cost, _notes). A manual stock-count correction: posts an
 * inventory_ledger movement (via inv_record_movement/InventoryService)
 * and an `inventory_adjustments` audit row pointing at it.
 *
 * `_direction` is one of 'increase'/'decrease' (inventory_adjustment_direction
 * enum); `_reason` is the inventory_adjustment_reason enum -- 'damage'
 * maps to ledger txn_type 'damage', everything else maps to
 * 'stock_adjustment', exactly as the original.
 */
class InvAdjustStockService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @throws AuthorizationException  not authorized for this shop
     * @throws \RuntimeException       bad quantity / insufficient stock (from InventoryService)
     */
    public function run(?string $uid, string $shopId, array $payload): array
    {
        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager', 'inventory_staff']))) {
            throw new AuthorizationException('permission denied');
        }

        $productId = (string) ($payload['product_id'] ?? '');
        $direction = (string) ($payload['direction'] ?? '');
        $reason = (string) ($payload['reason'] ?? '');
        $quantity = (float) ($payload['quantity'] ?? 0);
        $unitCost = (float) ($payload['unit_cost'] ?? 0);
        $notes = $payload['notes'] ?? null;

        if ($quantity <= 0) {
            throw new \RuntimeException('quantity must be > 0');
        }

        $txnType = $reason === 'damage' ? 'damage' : 'stock_adjustment';
        $qtyIn = $direction === 'increase' ? $quantity : 0;
        $qtyOut = $direction === 'increase' ? 0 : $quantity;

        return DB::transaction(function () use ($uid, $shopId, $productId, $direction, $reason, $quantity, $unitCost, $notes, $txnType, $qtyIn, $qtyOut) {
            $ledgerId = $this->inventory->recordLedgerMovement(
                $uid, $shopId, $productId, $txnType,
                $qtyIn, $qtyOut, $unitCost,
                'inventory_adjustment', null, $notes,
            );

            $adjustment = InventoryAdjustment::create([
                'shop_id' => $shopId,
                'product_id' => $productId,
                'direction' => $direction,
                'reason' => $reason,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'notes' => $notes,
                'ledger_id' => $ledgerId,
                'created_by' => $uid,
            ]);

            app(CountedStockUnits::class)->apply(
                $uid, $shopId, $productId, $direction === 'increase' ? 'increase' : 'decrease', $quantity, $unitCost,
                $direction === 'increase' ? 'adjustment_in' : 'adjustment_out', $adjustment->id, $notes,
            );

            return ['adjustment_id' => $adjustment->id];
        });
    }
}
