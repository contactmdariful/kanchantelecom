<?php

namespace App\Services\Inventory;

use App\Models\OpeningStock;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the SIMPLER Postgres overload of
 * inv_set_opening_stock(_shop_id, _product_id, _quantity, _unit_cost,
 * _opening_date, _notes) -- the 6-param version, which is the only one
 * the frontend actually calls (confirmed via grep on useInventory.ts;
 * the richer 9-param overload with batch_number/manufacturing_date/
 * expiry_date is defined in Postgres but never invoked from the UI, so
 * it was not ported).
 *
 * One-time per product/shop: records the initial stock quantity and
 * cost as an 'opening_stock' ledger movement, and an `opening_stock`
 * row pointing at it. Rejects a second call for the same product.
 */
class InvSetOpeningStockService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @throws AuthorizationException  permission denied
     * @throws \RuntimeException       opening stock already set for this product
     */
    public function run(?string $uid, string $shopId, array $payload): array
    {
        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager', 'inventory_staff']))) {
            throw new AuthorizationException('permission denied');
        }

        $productId = (string) ($payload['product_id'] ?? '');
        $quantity = (float) ($payload['quantity'] ?? 0);
        $unitCost = (float) ($payload['unit_cost'] ?? 0);
        $openingDate = $payload['opening_date'] ?? BdDate::today();
        $notes = $payload['notes'] ?? null;

        return DB::transaction(function () use ($uid, $shopId, $productId, $quantity, $unitCost, $openingDate, $notes) {
            $exists = OpeningStock::withoutShopScope()
                ->where('shop_id', $shopId)->where('product_id', $productId)
                ->exists();

            if ($exists) {
                throw new \RuntimeException('opening stock already set');
            }

            $ledgerId = $this->inventory->recordLedgerMovement(
                $uid, $shopId, $productId, 'opening_stock',
                $quantity, 0, $unitCost,
                'opening_stock', null, $notes,
            );

            $openingStock = OpeningStock::create([
                'shop_id' => $shopId,
                'product_id' => $productId,
                'opening_quantity' => $quantity,
                'opening_unit_cost' => $unitCost,
                'opening_date' => $openingDate,
                'notes' => $notes,
                'ledger_id' => $ledgerId,
                'created_by' => $uid,
            ]);

            app(CountedStockUnits::class)->apply(
                $uid, $shopId, $productId, 'increase', $quantity, $unitCost,
                'opening_stock', $openingStock->id, $notes,
            );

            return ['opening_stock_id' => $openingStock->id];
        });
    }
}
