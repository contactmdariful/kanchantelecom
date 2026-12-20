<?php

namespace App\Services\Purchasing;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\PurchaseReturnReplacement;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Services\Authz;
use App\Services\Party\SupplierQueryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Faithful port of pur_post_product_return(_payload jsonb). The
 * "customer-facing" purchase return flow (as opposed to
 * PurPostReturnService's port of pur_post_return, the older
 * GRN/batch/serial-based one): return specific supplier-purchased
 * units, optionally get replacement units back, and settle the net
 * difference as supplier credit, a cash refund, or both.
 *
 * Authorization: super_admin OR has_shop_role(uid, shop, ['shop_admin',
 * 'manager']); the supplier must belong to the shop.
 *
 * Idempotency: checked by explicit SELECT-then-return (same pattern,
 * and same disclosed inherited-schema-gap caveat around the missing
 * MySQL unique index, as CreateQuickPurchaseService's idempotency_key
 * handling - see that class's docblock).
 *
 * Returned-line stock picking has two independent paths, reproduced
 * exactly:
 *  - explicit `stock_item_ids` on a line: picks exactly those ids,
 *    constrained only to (shop_id, product_id, status='in_stock') -
 *    NOT constrained to this supplier at all (the caller named exact
 *    units, so no supplier cross-check is applied).
 *  - no explicit ids: auto-picks the oldest `quantity` in-stock units
 *    of this product whose owning purchase belongs to THIS supplier
 *    (and matching variant_id, if given) - a real asymmetry with the
 *    explicit path above, not a porting inconsistency.
 * Either way, only the FIRST picked unit's id is stored on the
 * purchase_return_items row's `stock_item_id` (a quantity > 1 return
 * line still only carries one representative unit reference) while
 * ALL picked units get their status flipped to 'returned' and get
 * their own stock_movements row - reproduced exactly, including the
 * apparent loss of per-unit traceability on the return_items row
 * itself for a multi-unit line.
 *
 * Replacement lines never set warranty_start_date/warranty_end_date
 * on the stock_items they create, regardless of the product's
 * warranty_duration_months - confirmed directly from the fetched
 * source (unlike create_quick_purchase/update_quick_purchase, which
 * do set warranty defaults on their own tracked-entry inserts). Also:
 * every replacement line is linked to whichever return line's
 * source_purchase_id happens to be picked first (a single
 * `LIMIT 1`, no per-product matching) - not necessarily the return
 * line for the SAME product being replaced.
 *
 * Settlement math (net = return_value - replacement_value):
 *  - net < 0 (replacement is worth more): credit_applied is NEGATIVE
 *    (the shop now owes the supplier) and cash is always 0.
 *  - net == 0: both zero.
 *  - net > 0: 'cash_refund' settlement takes the whole net as cash;
 *    otherwise cash is capped at whatever exceeds the supplier's
 *    pre-existing outstanding payable (net - outstanding), UNLESS the
 *    caller explicitly asked for more cash than that (_req_cash), in
 *    which case up to the full net may be paid as cash. credit_applied
 *    is then whatever of the remainder (net - cash) the outstanding
 *    payable can actually absorb (LEAST(net - cash, outstanding)) -
 *    it can never exceed the real payable.
 */
class PurPostProductReturnService
{
    public function __construct(private PurNextNumberService $numbering) {}

    public function run(?string $uid, array $payload): string
    {
        if (! $uid) {
            abort(403, 'not authenticated');
        }

        $shopId = ! empty($payload['shop_id']) ? (string) $payload['shop_id'] : null;
        $supplierId = ! empty($payload['supplier_id']) ? (string) $payload['supplier_id'] : null;
        if ($shopId === null || $supplierId === null) {
            abort(422, 'shop and supplier are required');
        }

        if (! (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $shopId, ['shop_admin', 'manager']))) {
            abort(403, 'permission denied');
        }
        if (! Supplier::withoutShopScope()->where('id', $supplierId)->where('shop_id', $shopId)->exists()) {
            abort(403, 'supplier does not belong to this shop');
        }

        $settlement = ! empty($payload['settlement_type']) ? (string) $payload['settlement_type'] : 'credit_due';
        if (! in_array($settlement, ['credit_due', 'cash_refund', 'exchange'], true)) {
            abort(422, 'invalid settlement type');
        }

        $items = $payload['items'] ?? [];
        if (! is_array($items) || count($items) === 0) {
            abort(422, 'at least one return item is required');
        }
        $reps = $payload['replacements'] ?? [];
        if (! is_array($reps)) {
            $reps = [];
        }

        $account = ! empty($payload['refund_account_id']) ? (string) $payload['refund_account_id'] : null;
        $reason = ! empty($payload['reason']) ? (string) $payload['reason'] : null;
        $notes = ! empty($payload['notes']) ? (string) $payload['notes'] : null;
        $idem = ! empty($payload['idempotency_key']) ? (string) $payload['idempotency_key'] : null;
        $reqCash = max((float) ($payload['cash_amount'] ?? 0), 0);

        if ($idem !== null) {
            $existing = PurchaseReturn::withoutShopScope()->where('shop_id', $shopId)->where('idempotency_key', $idem)->value('id');
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use (
            $uid, $shopId, $supplierId, $settlement, $account, $reason, $notes, $idem, $reqCash, $items, $reps
        ) {
            $outstanding = max(app(SupplierQueryService::class)->balance($supplierId), 0.0);

            $retNum = $this->numbering->next($shopId, 'return', 'PRT');
            $retId = (string) Str::uuid();
            PurchaseReturn::withoutShopScope()->insert([
                'id' => $retId,
                'shop_id' => $shopId,
                'return_number' => $retNum,
                'supplier_id' => $supplierId,
                'reason' => $reason,
                'notes' => $notes,
                'status' => 'draft',
                'settlement_type' => $settlement,
                'refund_account_id' => $account,
                'total_amount' => 0,
                'idempotency_key' => $idem,
                'created_by' => $uid,
            ]);

            $returnValue = 0.0;
            foreach ($items as $it) {
                $returnValue += $this->postReturnLine($shopId, $supplierId, $retId, $retNum, $it);
            }

            $replacementValue = 0.0;
            foreach ($reps as $rep) {
                $replacementValue += $this->postReplacementLine($shopId, $uid, $retId, $retNum, $rep);
            }

            $net = $returnValue - $replacementValue;
            $credit = 0.0;
            $cash = 0.0;

            if ($net < 0) {
                $credit = $net;
                $cash = 0.0;
            } elseif ($net == 0.0) {
                $credit = 0.0;
                $cash = 0.0;
            } else {
                if ($settlement === 'cash_refund') {
                    $cash = $net;
                } else {
                    $cash = min($reqCash, max($net - $outstanding, 0));
                    if ($reqCash > $cash) {
                        $cash = min($reqCash, $net);
                    }
                }
                $credit = min($net - $cash, $outstanding);

                if ($cash > 0) {
                    if ($account === null) {
                        abort(422, 'Select the account that receives the refund');
                    }
                    if (! \App\Models\Account::withoutShopScope()->where('id', $account)->where('shop_id', $shopId)->exists()) {
                        abort(403, 'refund account does not belong to this shop');
                    }
                    Transaction::create([
                        'shop_id' => $shopId,
                        'account_id' => $account,
                        'type' => 'credit',
                        'amount' => $cash,
                        'reference_type' => 'purchase_return',
                        'reference_id' => $retId,
                        'description' => "Supplier refund for purchase return {$retNum}",
                        'created_by' => $uid,
                        'date' => \App\Services\BdDate::today(),
                    ]);
                }
            }

            $sourcePurchaseId = PurchaseReturnItem::query()
                ->where('return_id', $retId)->whereNotNull('source_purchase_id')
                ->value('source_purchase_id');

            PurchaseReturn::withoutShopScope()->where('id', $retId)->update([
                'status' => 'posted',
                'total_amount' => $returnValue,
                'return_value' => $returnValue,
                'replacement_value' => $replacementValue,
                'net_adjustment' => $net,
                'credit_applied' => $credit,
                'cash_refund_amount' => $cash,
                'refund_account_id' => $cash > 0 ? $account : null,
                'purchase_id' => $sourcePurchaseId,
                'posted_at' => now(),
                'updated_at' => now(),
            ]);

            return $retId;
        });
    }

    private function postReturnLine(string $shopId, string $supplierId, string $retId, string $retNum, array $it): float
    {
        $pid = ! empty($it['product_id']) ? (string) $it['product_id'] : null;
        $vid = ! empty($it['variant_id']) ? (string) $it['variant_id'] : null;
        $qty = (float) ($it['quantity'] ?? 0);
        $unitCost = (float) ($it['unit_cost'] ?? 0);
        $condition = ! empty($it['condition']) ? (string) $it['condition'] : 'good';

        if ($pid === null) {
            abort(422, 'product is required on every return line');
        }
        if ($qty <= 0 || $qty != floor($qty)) {
            abort(422, 'return quantity must be a whole number greater than zero');
        }
        if ($unitCost < 0) {
            abort(422, 'unit cost cannot be negative');
        }
        if (! in_array($condition, ['good', 'damaged', 'defective'], true)) {
            abort(422, 'invalid condition');
        }

        $purchased = (float) PurchaseItem::withoutShopScope()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.shop_id', $shopId)->where('purchases.supplier_id', $supplierId)
            ->where('purchases.status', '<>', 'cancelled')->where('purchase_items.product_id', $pid)
            ->sum('purchase_items.quantity');

        $already = (float) PurchaseReturnItem::query()
            ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.return_id')
            ->where('purchase_returns.shop_id', $shopId)->where('purchase_returns.supplier_id', $supplierId)
            ->where('purchase_returns.status', 'posted')->whereNull('purchase_returns.deleted_at')
            ->where('purchase_return_items.product_id', $pid)
            ->sum('purchase_return_items.quantity');

        if ($qty > ($purchased - $already)) {
            $remain = max($purchased - $already, 0);
            abort(422, "Cannot return {$qty} units: only {$remain} remain returnable for this supplier");
        }

        $explicit = null;
        if (! empty($it['stock_item_ids']) && is_array($it['stock_item_ids'])) {
            $explicit = array_values($it['stock_item_ids']);
        }

        if ($explicit !== null) {
            if (count($explicit) !== (int) $qty) {
                abort(422, 'Selected unit count does not match the return quantity');
            }
            $picked = StockItem::withoutShopScope()
                ->whereIn('id', $explicit)->where('shop_id', $shopId)
                ->where('product_id', $pid)->where('status', 'in_stock')
                ->lockForUpdate()
                ->pluck('id')->all();
        } else {
            $picked = StockItem::withoutShopScope()
                ->join('purchases', 'purchases.id', '=', 'stock_items.purchase_id')
                ->where('stock_items.shop_id', $shopId)->where('stock_items.product_id', $pid)
                ->where('stock_items.status', 'in_stock')->where('purchases.supplier_id', $supplierId)
                // Original: (_vid IS NULL OR si.variant_id IS NOT DISTINCT FROM _vid)
                // -- a NULL _vid applies NO variant filter at all (matches
                // units of any variant, not just unset ones).
                ->when($vid !== null, fn ($q) => $q->where('stock_items.variant_id', $vid))
                ->orderBy('stock_items.created_at')->orderBy('stock_items.id')
                ->limit((int) $qty)
                ->lockForUpdate()
                ->pluck('stock_items.id')->all();
        }

        if (count($picked) !== (int) $qty) {
            abort(422, "Not enough in-stock units of this product from this supplier to return {$qty} unit(s)");
        }

        $srcPurchase = StockItem::withoutShopScope()->where('id', $picked[0])->value('purchase_id');

        PurchaseReturnItem::create([
            'return_id' => $retId,
            'product_id' => $pid,
            'variant_id' => $vid,
            'quantity' => $qty,
            'unit_cost' => $unitCost,
            'source_purchase_id' => $srcPurchase,
            'stock_item_id' => $picked[0],
            'condition' => $condition,
        ]);

        StockItem::withoutShopScope()->whereIn('id', $picked)->update(['status' => 'returned']);

        foreach ($picked as $unitId) {
            StockMovement::create([
                'shop_id' => $shopId,
                'stock_item_id' => $unitId,
                'product_id' => $pid,
                'variant_id' => $vid,
                'movement_type' => 'purchase_return_out',
                'reference_type' => 'purchase_return',
                'reference_id' => $retId,
                'quantity' => 1,
                'note' => "Purchase return {$retNum}",
            ]);
        }

        return $qty * $unitCost;
    }

    private function postReplacementLine(string $shopId, ?string $uid, string $retId, string $retNum, array $rep): float
    {
        $pid = ! empty($rep['product_id']) ? (string) $rep['product_id'] : null;
        $vid = ! empty($rep['variant_id']) ? (string) $rep['variant_id'] : null;
        $qty = (float) ($rep['quantity'] ?? 0);
        $unitCost = (float) ($rep['unit_cost'] ?? 0);

        if ($pid === null) {
            abort(422, 'product is required on every replacement line');
        }
        if ($qty <= 0 || $qty != floor($qty)) {
            abort(422, 'replacement quantity must be a whole number greater than zero');
        }

        $product = Product::withoutShopScope()->where('id', $pid)->where('shop_id', $shopId)->first();
        if (! $product) {
            abort(422, 'replacement product not found in this shop');
        }
        $barcode = $product->barcode ?? '';

        $srcPurchase = PurchaseReturnItem::query()
            ->where('return_id', $retId)->whereNotNull('source_purchase_id')
            ->value('source_purchase_id');

        $entries = $rep['entries'] ?? [];
        $entries = is_array($entries) ? $entries : [];

        if (in_array($product->track_type, ['imei', 'serial'], true) && count($entries) > 0) {
            if (count($entries) !== (int) $qty) {
                abort(422, "Provide exactly {$qty} serial/IMEI value(s) for the replacement");
            }
            foreach ($entries as $entry) {
                $code = $entry['imei1'] ?? $entry['serial_number'] ?? $entry['code'] ?? null;
                $code = ($code !== null && trim((string) $code) !== '') ? $code : null;

                $stockItem = StockItem::create([
                    'shop_id' => $shopId,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'purchase_id' => $srcPurchase,
                    'cost_price' => $unitCost,
                    'barcode' => $code ?? $barcode,
                    'imei1' => $product->track_type === 'imei' ? $code : null,
                    'serial_number' => $product->track_type === 'serial' ? $code : null,
                    'status' => 'in_stock',
                ]);

                StockMovement::create([
                    'shop_id' => $shopId,
                    'stock_item_id' => $stockItem->id,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'movement_type' => 'purchase_return_in',
                    'reference_type' => 'purchase_return',
                    'reference_id' => $retId,
                    'quantity' => 1,
                    'note' => "Replacement for {$retNum}",
                    'created_by' => $uid,
                ]);

                PurchaseReturnReplacement::create([
                    'return_id' => $retId,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'quantity' => 1,
                    'unit_cost' => $unitCost,
                    'stock_item_id' => $stockItem->id,
                    'imei1' => $product->track_type === 'imei' ? $code : null,
                    'serial_number' => $product->track_type === 'serial' ? $code : null,
                ]);
            }
        } else {
            for ($i = 0; $i < (int) $qty; $i++) {
                $stockItem = StockItem::create([
                    'shop_id' => $shopId,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'purchase_id' => $srcPurchase,
                    'cost_price' => $unitCost,
                    'barcode' => $barcode,
                    'status' => 'in_stock',
                ]);

                StockMovement::create([
                    'shop_id' => $shopId,
                    'stock_item_id' => $stockItem->id,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'movement_type' => 'purchase_return_in',
                    'reference_type' => 'purchase_return',
                    'reference_id' => $retId,
                    'quantity' => 1,
                    'note' => "Replacement for {$retNum}",
                    'created_by' => $uid,
                ]);

                PurchaseReturnReplacement::create([
                    'return_id' => $retId,
                    'product_id' => $pid,
                    'variant_id' => $vid,
                    'quantity' => 1,
                    'unit_cost' => $unitCost,
                    'stock_item_id' => $stockItem->id,
                ]);
            }
        }

        return $qty * $unitCost;
    }
}
