<?php

namespace App\Services\Inventory;

use App\Models\AuditLog;
use App\Models\DamagedItem;
use App\Models\ReturnItem;
use App\Models\SalesReturn;
use App\Models\StockItem;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Puts a damaged (not yet scrapped) unit back into sellable stock: the unit was
 * marked damaged by mistake, or has been repaired. If it came from a customer
 * return, that return line becomes "good" so profit reports agree with stock.
 */
class RestoreDamagedItemService
{
    public function run(?string $uid, string $shopId, string $stockItemId): array
    {
        if (! $uid || ! Authz::isManager($uid)) {
            throw new AuthorizationException('Only a manager or shop admin can put a damaged item back into stock');
        }

        return DB::transaction(function () use ($uid, $shopId, $stockItemId) {
            $unit = StockItem::withoutShopScope()->where('id', $stockItemId)->lockForUpdate()->first();

            if (! $unit || $unit->shop_id !== $shopId) {
                throw new AuthorizationException('Item not found in the active shop');
            }
            if ($unit->status !== 'damaged') {
                throw new \RuntimeException('Only a damaged item can be put back into stock');
            }

            $unit->update(['status' => 'in_stock']);

            DamagedItem::withoutShopScope()->where('stock_item_id', $unit->id)
                ->where('shop_id', $shopId)->where('status', 'damaged')->delete();

            ReturnItem::where('stock_item_id', $unit->id)->where('condition', 'damaged')
                ->whereIn('return_id', SalesReturn::withoutShopScope()->where('shop_id', $shopId)
                    ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', false))->select('id'))
                ->get()
                ->each(fn (ReturnItem $line) => $line->forceFill([
                    'condition' => 'good',
                    'cogs_reversal' => (float) $line->original_unit_cost * (float) ($line->quantity ?: 1),
                ])->save());

            AuditLog::create([
                'shop_id' => $shopId,
                'user_id' => $uid,
                'action' => 'restore',
                'entity_type' => 'stock_item',
                'entity_id' => $unit->id,
                'details' => ['from' => 'damaged', 'to' => 'in_stock'],
            ]);

            return ['success' => true];
        });
    }
}
