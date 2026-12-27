<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockItem;
use App\Models\StockMovement;

/**
 * Sellable stock is the set of in_stock stock_items. Manual adjustments and
 * opening stock used to write only the inventory ledger, so they reported
 * success while the stock never changed. This keeps the units in step for
 * products that are counted (not tracked by IMEI / serial).
 */
class CountedStockUnits
{
    public function apply(
        ?string $uid,
        string $shopId,
        string $productId,
        string $direction,
        float $quantity,
        float $unitCost,
        string $movementType,
        ?string $referenceId = null,
        ?string $note = null,
    ): void {
        $product = Product::where('shop_id', $shopId)->where('id', $productId)->lockForUpdate()->first();

        if (! $product) {
            throw new \RuntimeException('product not found');
        }
        if (in_array($product->track_type, ['imei', 'serial'], true)) {
            throw new \RuntimeException('This product is tracked by IMEI/serial. Add units from Purchases and remove them from Damage.');
        }
        if ($quantity < 0 || $quantity != floor($quantity) || $quantity > 10000) {
            throw new \RuntimeException('Quantity must be a whole number up to 10,000.');
        }

        $count = (int) $quantity;

        if ($direction === 'increase') {
            $cost = $unitCost > 0 ? $unitCost : (float) ($product->cost_price ?: $product->purchase_price ?: 0);
            for ($i = 0; $i < $count; $i++) {
                $item = StockItem::create([
                    'shop_id' => $shopId,
                    'product_id' => $productId,
                    'cost_price' => $cost,
                    'barcode' => $product->barcode ?: ($product->product_code ?: 'UNIT'),
                    'status' => 'in_stock',
                ]);
                $this->movement($uid, $shopId, $productId, $item->id, $movementType, $referenceId, $note);
            }

            return;
        }

        $items = StockItem::where('shop_id', $shopId)->where('product_id', $productId)->where('status', 'in_stock')
            ->orderBy('created_at')->orderBy('id')->limit($count)->lockForUpdate()->get();

        if ($items->count() < $count) {
            throw new \RuntimeException("Only {$items->count()} in stock.");
        }

        foreach ($items as $item) {
            StockItem::where('id', $item->id)->update(['status' => 'scrapped']);
            $this->movement($uid, $shopId, $productId, $item->id, $movementType, $referenceId, $note);
        }
    }

    private function movement(?string $uid, string $shopId, string $productId, string $itemId, string $type, ?string $referenceId, ?string $note): void
    {
        StockMovement::create([
            'shop_id' => $shopId,
            'stock_item_id' => $itemId,
            'product_id' => $productId,
            'movement_type' => $type,
            'reference_type' => 'inventory',
            'reference_id' => $referenceId,
            'quantity' => 1,
            'note' => $note,
            'created_by' => $uid,
        ]);
    }
}
