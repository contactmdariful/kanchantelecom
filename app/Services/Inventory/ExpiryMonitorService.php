<?php

namespace App\Services\Inventory;

use App\Models\BatchExpiryStatusView;
use App\Models\InventoryBatch;
use App\Models\StockItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Support\Facades\DB;

/**
 * Lots of expiry-tracked products. The expiry date is also the last day the
 * supplier takes the goods back. Quantity is the number of units of the lot
 * still in stock, so sold, returned and damaged units drop out.
 */
class ExpiryMonitorService
{
    private function authorize(?string $callerId, string $shopId, bool $manage = false): void
    {
        if (! $callerId) {
            abort(403, 'not authenticated');
        }
        $ok = Authz::isSuperAdmin($callerId) || ($manage
            ? Authz::hasShopRole($callerId, $shopId, ['shop_admin', 'manager'])
            : Authz::isShopMember($callerId, $shopId));
        if (! $ok) {
            abort(403, 'permission denied');
        }
    }

    private function batchStatusRows(string $shopId): array
    {
        $rows = BatchExpiryStatusView::query()->where('shop_id', $shopId)->get();
        $products = Product::withoutShopScope()->whereIn('id', $rows->pluck('product_id')->unique())
            ->get(['id', 'name', 'product_code'])->keyBy('id');

        return $rows->map(fn ($r) => [
            'batch_id' => $r->batch_id,
            'product_id' => $r->product_id,
            'product_name' => $products[$r->product_id]->name ?? '',
            'product_code' => $products[$r->product_id]->product_code ?? null,
            'batch_number' => $r->batch_number,
            'manufacturing_date' => $r->manufacturing_date ? substr((string) $r->manufacturing_date, 0, 10) : null,
            'expiry_date' => substr((string) $r->expiry_date, 0, 10),
            'unit_cost' => (float) $r->unit_cost,
            'quantity_on_hand' => (float) $r->quantity_on_hand,
            'stock_value' => round((float) $r->stock_value, 2),
            'days_remaining' => (int) $r->days_remaining,
            'status' => $r->status,
        ])->all();
    }

    /** In-stock units of expiry products that have no date yet, per product. */
    public function undated(?string $callerId, string $shopId): array
    {
        $this->authorize($callerId, $shopId);

        return StockItem::withoutShopScope()
            ->join('products', 'products.id', '=', 'stock_items.product_id')
            ->where('stock_items.shop_id', $shopId)->where('stock_items.status', 'in_stock')
            ->whereNull('stock_items.batch_id')->where('products.has_expiry', 1)
            ->groupBy('products.id', 'products.name', 'products.product_code', 'products.shelf_life_value', 'products.shelf_life_unit')
            ->orderBy('products.name')
            ->selectRaw('products.id as product_id, products.name as product_name, products.product_code, products.shelf_life_value, products.shelf_life_unit, COUNT(*) as quantity')
            ->toBase()->get()
            ->map(fn ($r) => (array) $r)->all();
    }

    /** Gives a date to stock that was on the shelf without one. Returns the lot id. */
    public function setStockExpiry(?string $callerId, string $shopId, string $productId, int $quantity, ?string $start, ?string $expiry): string
    {
        $this->authorize($callerId, $shopId, true);

        $product = Product::withoutShopScope()->where('id', $productId)->where('shop_id', $shopId)->first();
        if (! $product || ! $product->has_expiry) {
            abort(422, 'This product does not have expiry tracking enabled.');
        }
        [$start, $expiry] = ExpiryDates::resolve($product, $start, $expiry, BdDate::today());

        return DB::transaction(function () use ($callerId, $shopId, $product, $quantity, $start, $expiry) {
            $units = StockItem::withoutShopScope()
                ->where('shop_id', $shopId)->where('product_id', $product->id)
                ->where('status', 'in_stock')->whereNull('batch_id')
                ->orderBy('created_at')->orderBy('id')
                ->lockForUpdate()->get(['id', 'cost_price']);
            if ($quantity < 1 || $quantity > $units->count()) {
                abort(422, "Quantity must be between 1 and {$units->count()}.");
            }
            $units = $units->take($quantity);

            $batch = InventoryBatch::create([
                'shop_id' => $shopId,
                'product_id' => $product->id,
                'batch_number' => 'SET-'.now('Asia/Dhaka')->format('ymd-His'),
                'manufacturing_date' => $start,
                'expiry_date' => $expiry,
                'unit_cost' => round((float) $units->avg('cost_price'), 2),
                'quantity_received' => $quantity,
                'status' => 'active',
                'notes' => 'Date set for existing stock',
                'created_by' => $callerId,
            ]);
            StockItem::withoutShopScope()->whereIn('id', $units->pluck('id'))->update(['batch_id' => $batch->id]);

            return $batch->id;
        });
    }

    /** Corrects a mistyped date on a lot. */
    public function updateBatchExpiry(?string $callerId, string $batchId, ?string $start, ?string $expiry): bool
    {
        $batch = InventoryBatch::withoutShopScope()->findOrFail($batchId);
        $this->authorize($callerId, $batch->shop_id, true);
        $product = Product::withoutShopScope()->findOrFail($batch->product_id);
        if (! $expiry) {
            abort(422, 'Expiry date is required.');
        }
        $start = $start ?: $batch->manufacturing_date?->toDateString();
        if ($start && $expiry < $start) {
            abort(422, "Expiry date of \"{$product->name}\" cannot be before its start date ({$start}).");
        }
        $batch->update(['manufacturing_date' => $start, 'expiry_date' => $expiry, 'updated_at' => now()]);

        return true;
    }

    /** get_expiry_monitor */
    public function monitor(
        ?string $callerId,
        string $shopId,
        ?string $status,
        ?string $productId,
        ?string $supplierId,
        ?string $from,
        ?string $to,
        int $limit = 50,
        int $offset = 0
    ): array {
        $this->authorize($callerId, $shopId);

        $rows = array_filter($this->batchStatusRows($shopId), fn ($r) => $r['quantity_on_hand'] > 0);

        // A lot's supplier is the one on the purchase its units came from.
        $supplierByBatch = StockItem::withoutShopScope()
            ->join('purchases', 'purchases.id', '=', 'stock_items.purchase_id')
            ->where('stock_items.shop_id', $shopId)->whereNotNull('stock_items.batch_id')
            ->pluck('purchases.supplier_id', 'stock_items.batch_id')->all();

        $out = [];
        foreach ($rows as $r) {
            $batchSupplierId = $supplierByBatch[$r['batch_id']] ?? null;

            if ($status) {
                if ($status === 'at_risk') {
                    if (! in_array($r['status'], ['nearing_expiry', 'expired'], true)) {
                        continue;
                    }
                } elseif ($r['status'] !== $status) {
                    continue;
                }
            }
            if ($productId && $r['product_id'] !== $productId) {
                continue;
            }
            if ($supplierId && $batchSupplierId !== $supplierId) {
                continue;
            }
            if ($from && $r['expiry_date'] < $from) {
                continue;
            }
            if ($to && $r['expiry_date'] > $to) {
                continue;
            }

            $supplier = $batchSupplierId ? Supplier::find($batchSupplierId) : null;

            $out[] = [
                'batch_id' => $r['batch_id'],
                'product_id' => $r['product_id'],
                'product_name' => $r['product_name'],
                'product_code' => $r['product_code'],
                'batch_number' => $r['batch_number'],
                'manufacturing_date' => $r['manufacturing_date'],
                'expiry_date' => $r['expiry_date'],
                'days_remaining' => $r['days_remaining'],
                'quantity_on_hand' => $r['quantity_on_hand'],
                'unit_cost' => $r['unit_cost'],
                'stock_value' => $r['stock_value'],
                'status' => $r['status'],
                'supplier_id' => $batchSupplierId,
                'supplier_name' => $supplier?->name,
                'supplier_is_opening' => $supplier !== null && mb_strtolower(trim($supplier->name)) === 'opening stock',
            ];
        }

        usort($out, function ($a, $b) {
            // expiry_date ASC NULLS LAST, then product_name
            if ($a['expiry_date'] !== $b['expiry_date']) {
                if ($a['expiry_date'] === null) {
                    return 1;
                }
                if ($b['expiry_date'] === null) {
                    return -1;
                }

                return strcmp($a['expiry_date'], $b['expiry_date']);
            }

            return strcmp((string) $a['product_name'], (string) $b['product_name']);
        });

        $totalCount = count($out);
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);

        return array_map(
            fn ($r) => $r + ['total_count' => $totalCount],
            array_slice($out, $offset, $limit)
        );
    }

    /** get_expiry_monitor_summary */
    public function summary(?string $callerId, string $shopId): array
    {
        $this->authorize($callerId, $shopId);

        $rows = array_filter($this->batchStatusRows($shopId), fn ($r) => $r['quantity_on_hand'] > 0);

        // return_now is kept at zero for older clients: the expiry date is the
        // return deadline itself, so there is no separate window any more.
        $counts = ['fresh' => 0, 'nearing_expiry' => 0, 'return_now' => 0, 'expired' => 0];
        $values = ['nearing_expiry' => 0.0, 'return_now' => 0.0, 'expired' => 0.0];

        foreach ($rows as $r) {
            $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
            if (isset($values[$r['status']])) {
                $values[$r['status']] += $r['stock_value'];
            }
        }

        return [
            'fresh_count' => $counts['fresh'],
            'nearing_expiry_count' => $counts['nearing_expiry'],
            'return_now_count' => $counts['return_now'],
            'expired_count' => $counts['expired'],
            'nearing_expiry_value' => round($values['nearing_expiry'], 2),
            'return_now_value' => round($values['return_now'], 2),
            'expired_value' => round($values['expired'], 2),
        ];
    }
}
