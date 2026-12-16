<?php

namespace App\Services\Inventory;

use App\Models\DamagedItem;
use App\Models\StockItem;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * scrap_damaged_item(_id, _stock_item_id, _scrap_value). Manager/shop_admin/
 * super_admin only (is_manager_in_shop() -> Authz::isManager()).
 */
class ScrapDamagedItemService
{
    /**
     * @throws AuthorizationException  permission denied / cross-shop damaged item or stock item
     * @throws \RuntimeException       damaged item / stock item not found
     */
    public function run(?string $uid, string $shopId, string $damagedItemId, string $stockItemId, ?float $scrapValue = null): array
    {
        if (! Authz::isManager($uid)) {
            throw new AuthorizationException('permission denied: scrapping inventory requires manager, shop admin, or super admin role');
        }

        return DB::transaction(function () use ($shopId, $damagedItemId, $stockItemId, $scrapValue) {
            $damagedItem = DamagedItem::withoutShopScope()->where('id', $damagedItemId)->lockForUpdate()->first();

            if (! $damagedItem) {
                throw new \RuntimeException('Damaged item not found');
            }
            if ($damagedItem->shop_id !== $shopId) {
                throw new AuthorizationException('Damaged item belongs to a different shop');
            }

            $stockItem = StockItem::withoutShopScope()->where('id', $stockItemId)->lockForUpdate()->first();

            if (! $stockItem) {
                throw new \RuntimeException('Stock item not found');
            }
            if ($stockItem->shop_id !== $shopId) {
                throw new AuthorizationException('Stock item belongs to a different shop');
            }

            $damagedItem->update([
                'status' => 'scrapped',
                'scrapped_date' => BdDate::today(),
                'scrap_value' => $scrapValue ?? $damagedItem->scrap_value,
            ]);

            if ($stockItem->status === 'damaged') {
                $stockItem->update(['status' => 'scrapped']);
            }

            return ['success' => true];
        });
    }
}
