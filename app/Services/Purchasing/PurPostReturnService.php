<?php

namespace App\Services\Purchasing;

use App\Models\InventorySerial;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\SupplierPurchaseBalance;
use App\Services\Authz;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of pur_post_return(_shop_id, _supplier_id, _grn_id,
 * _reason, _items). Postgres actually has TWO overloads of this
 * function (confirmed via pg_get_functiondef on 2026-12-20): this
 * original 5-arg one, and a newer 6-arg one adding an optional
 * `_purchase_id` parameter with stricter purchase_item_id lineage and
 * a different permission-denied message. Every call site in the
 * frontend repo (`dokan-managment` -- grep of
 * src/components/inventory/ReturnBatchDialog.tsx and
 * src/hooks/usePurchasing.ts) passes exactly the 5 keys this overload
 * takes and never `_purchase_id`; Postgres's overload resolution
 * picks the candidate needing the fewest defaulted parameters for an
 * otherwise-ambiguous named-argument call, so a 5-key call always
 * resolves to THIS overload, never the 6-arg one. The 6-arg overload
 * is therefore dead code from the frontend's perspective and is not
 * ported (RpcDispatcher routes by function name only, with no
 * overload concept, so porting both would require guessing which one
 * a real caller "meant" -- evidence says there is only one real
 * caller shape).
 *
 * A generic, GRN/batch/serial-based purchase return: records an
 * inventory_ledger movement per line (via the already-existing
 * InventoryService::recordLedgerMovement() port of
 * inv_record_movement()'s simpler overload), inserts a
 * purchase_return_items row carrying that movement's ledger_id,
 * marks a referenced inventory_serials row 'returned', and reduces
 * the supplier's running purchase_total by the full return value
 * (a purchase return is a negative purchase, in this ledger's model).
 */
class PurPostReturnService
{
    public function __construct(private InventoryService $inventory, private PurNextNumberService $numbering) {}

    public function run(?string $uid, string $shopId, string $supplierId, ?string $grnId, ?string $reason, array $items): string
    {
        if (! $uid) {
            abort(403, 'not authenticated');
        }
        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            abort(403, 'permission denied');
        }
        if (count($items) === 0) {
            abort(422, 'at least one item required');
        }

        return DB::transaction(function () use ($uid, $shopId, $supplierId, $grnId, $reason, $items) {
            $retNum = $this->numbering->next($shopId, 'return', 'PRT');

            $retId = (string) \Illuminate\Support\Str::uuid();
            PurchaseReturn::withoutShopScope()->insert([
                'id' => $retId,
                'shop_id' => $shopId,
                'return_number' => $retNum,
                'supplier_id' => $supplierId,
                'grn_id' => $grnId,
                'reason' => $reason,
                'status' => 'draft',
                'total_amount' => 0,
                'created_by' => $uid,
            ]);

            $total = 0.0;
            foreach ($items as $item) {
                $productId = (string) ($item['product_id'] ?? '');
                $qty = (float) ($item['quantity'] ?? 0);
                $unitCost = (float) ($item['unit_cost'] ?? 0);
                $batchId = ! empty($item['batch_id']) ? (string) $item['batch_id'] : null;
                $serialId = ! empty($item['serial_id']) ? (string) $item['serial_id'] : null;

                if ($qty <= 0) {
                    abort(422, 'quantity must be > 0');
                }

                $ledgerId = $this->inventory->recordLedgerMovement(
                    $uid, $shopId, $productId, 'purchase_return',
                    0.0, $qty, $unitCost,
                    'purchase_return', $retId, $reason,
                    $batchId, $serialId,
                );

                PurchaseReturnItem::create([
                    'return_id' => $retId,
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'batch_id' => $batchId,
                    'serial_id' => $serialId,
                    'ledger_id' => $ledgerId,
                ]);

                if ($serialId !== null) {
                    InventorySerial::withoutShopScope()->where('id', $serialId)->update(['status' => 'returned']);
                }

                $total += $qty * $unitCost;
            }

            PurchaseReturn::withoutShopScope()->where('id', $retId)->update([
                'total_amount' => $total,
                'status' => 'posted',
                'updated_at' => now(),
            ]);

            $updated = SupplierPurchaseBalance::withoutShopScope()
                ->where('shop_id', $shopId)->where('supplier_id', $supplierId)
                ->update([
                    'purchase_total' => DB::raw('purchase_total - ('.$total.')'),
                    'updated_at' => now(),
                ]);
            if ($updated === 0) {
                SupplierPurchaseBalance::withoutShopScope()->create([
                    'shop_id' => $shopId,
                    'supplier_id' => $supplierId,
                    'purchase_total' => -$total,
                ]);
            }

            return $retId;
        });
    }
}
