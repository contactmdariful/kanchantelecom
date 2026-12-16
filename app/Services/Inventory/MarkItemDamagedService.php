<?php

namespace App\Services\Inventory;

use App\Models\DamagedItem;
use App\Models\StockItem;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the Postgres RPC
 * mark_item_damaged(_stock_item_id, _reason, _estimated_loss, _scrap_value,
 * _notes). Any authenticated shop member may call this (the original only
 * checks `auth.uid() IS NOT NULL`, no role gate at all) -- deliberately
 * preserved, not widened or narrowed.
 */
class MarkItemDamagedService
{
    /**
     * @throws AuthorizationException  not authenticated / item not found in the active shop
     * @throws \RuntimeException       missing reason / item sold / item not in-stock
     */
    public function run(?string $uid, string $shopId, array $payload): array
    {
        if (! $uid) {
            throw new AuthorizationException('Not authenticated');
        }

        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw new \RuntimeException('Damage reason is required');
        }

        $stockItemId = (string) ($payload['stock_item_id'] ?? '');
        $estimatedLoss = $payload['estimated_loss'] ?? null;
        $scrapValue = (float) ($payload['scrap_value'] ?? 0);
        $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : null;
        $notes = ($notes === '') ? null : $notes;

        return DB::transaction(function () use ($uid, $shopId, $stockItemId, $reason, $estimatedLoss, $scrapValue, $notes) {
            $stockItem = StockItem::withoutShopScope()->where('id', $stockItemId)->lockForUpdate()->first();

            if (! $stockItem || $stockItem->shop_id !== $shopId) {
                throw new AuthorizationException('Item not found in the active shop');
            }

            if ($stockItem->status === 'sold') {
                throw new \RuntimeException(
                    'This unit is sold to a customer. Use Returns and choose condition "Damaged" so the customer refund/exchange is recorded.'
                );
            }
            if ($stockItem->status !== 'in_stock') {
                throw new \RuntimeException("Item is {$stockItem->status} — only in-stock items can be marked damaged");
            }

            $damagedItem = DamagedItem::create([
                'shop_id' => $shopId,
                'stock_item_id' => $stockItemId,
                'reason' => $reason,
                'estimated_loss' => $estimatedLoss ?? ($stockItem->cost_price ?? 0),
                'scrap_value' => $scrapValue,
                'notes' => $notes,
                'status' => 'damaged',
                'created_by' => $uid,
            ]);

            $stockItem->update(['status' => 'damaged']);

            return ['damaged_item_id' => $damagedItem->id];
        });
    }
}
