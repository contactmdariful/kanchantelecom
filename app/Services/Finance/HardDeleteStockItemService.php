<?php

namespace App\Services\Finance;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of hard_delete_stock_item(_stock_item_id uuid). Requires
 * an active shop and Authz::isAdminOrSuper($uid). Refuses to delete a
 * stock item whose status is 'sold' (the caller must cancel the sale
 * first) - the original's only hard safety check; sale_items and
 * stock_movements rows referencing this stock item are deleted
 * unconditionally regardless of count, matching the original exactly.
 */
class HardDeleteStockItemService
{
    public function delete(?string $uid, string $stockItemId): array
    {
        $shopId = Authz::assertActiveShop($uid);

        if (! Authz::isAdminOrSuper($uid)) {
            abort(403, 'Only Shop Admin or Super Admin can permanently delete stock items');
        }

        $item = StockItem::withoutShopScope()->find($stockItemId);
        if (! $item) {
            abort(404, 'Stock item not found');
        }

        if ($item->shop_id !== $shopId) {
            abort(403, 'Stock item belongs to a different shop');
        }

        if ($item->status === 'sold') {
            abort(422, 'Cannot delete a sold stock item. Cancel the sale first.');
        }

        $productName = Product::withoutShopScope()->where('id', $item->product_id)->value('name');

        $details = [
            'shop_id' => $shopId,
            'product_name' => $productName,
            'product_id' => $item->product_id,
            'imei1' => $item->imei1,
            'imei2' => $item->imei2,
            'serial_number' => $item->serial_number,
            'status' => $item->status,
            'cost_price' => $item->cost_price,
        ];

        DB::transaction(function () use ($stockItemId, $uid, $details) {
            SaleItem::withoutShopScope()->where('stock_item_id', $stockItemId)->delete();
            StockMovement::withoutShopScope()->where('stock_item_id', $stockItemId)->delete();
            StockItem::withoutShopScope()->where('id', $stockItemId)->delete();

            AuditLog::create([
                'user_id' => $uid,
                'entity_type' => 'stock_item',
                'entity_id' => $stockItemId,
                'action' => 'hard_delete',
                'details' => $details,
            ]);
        });

        return ['deleted' => true, 'stock_item_id' => $stockItemId];
    }
}
