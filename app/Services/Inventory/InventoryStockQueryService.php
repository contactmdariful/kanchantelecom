<?php

namespace App\Services\Inventory;

use App\Models\InventoryLedger;
use App\Models\Product;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of 3 read-only Postgres RPCs built on the
 * `v_inventory_current_stock` view (per-product in-stock count and
 * average cost of its in_stock stock_items):
 * inv_list_current_stock, inv_list_movements, inv_stock_valuation.
 */
class InventoryStockQueryService
{
    /**
     * Mirrors v_inventory_current_stock: for a given shop, every
     * product joined to a LATERAL aggregate of its in_stock stock_items
     * (count + AVG(NULLIF(cost_price, 0))).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function currentStockRows(string $shopId): \Illuminate\Support\Collection
    {
        $agg = DB::table('stock_items')
            ->select('product_id', DB::raw('COUNT(*) as in_stock_count'), DB::raw('AVG(NULLIF(cost_price, 0)) as avg_cost'))
            ->where('shop_id', $shopId)
            ->where('status', 'in_stock')
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        $products = Product::where('shop_id', $shopId)->get();

        return $products->map(function ($p) use ($agg) {
            $a = $agg->get($p->id);
            $inStockCount = (float) ($a->in_stock_count ?? 0);
            $avgCost = round((float) ($a->avg_cost ?? 0), 2);
            $threshold = $p->low_stock_threshold ?? $p->low_stock_limit;

            $stockStatus = 'healthy';
            if ($inStockCount <= 0) {
                $stockStatus = 'out_of_stock';
            } elseif ($threshold !== null && $inStockCount <= $threshold) {
                $stockStatus = 'low_stock';
            }

            return [
                'product_id' => $p->id,
                'product_code' => $p->product_code,
                'name' => $p->name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'category_id' => $p->category_id,
                'brand_id' => $p->brand_id,
                'status' => $p->status,
                'track_stock' => $p->track_stock,
                'tracking_mode' => $p->tracking_mode,
                'available_stock' => round($inStockCount, 3),
                'avg_unit_cost' => $avgCost,
                'stock_status' => $stockStatus,
            ];
        });
    }

    /** inv_list_current_stock */
    public function listCurrentStock(
        ?string $callerId,
        string $shopId,
        ?string $search,
        ?string $categoryId,
        ?string $brandId,
        ?string $status,
        ?string $tracking,
        int $limit = 50,
        int $offset = 0
    ): array {
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }

        $rows = $this->currentStockRows($shopId);

        if ($search) {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function ($r) use ($needle) {
                foreach (['name', 'product_code', 'sku', 'barcode'] as $field) {
                    if ($r[$field] !== null && str_contains(mb_strtolower((string) $r[$field]), $needle)) {
                        return true;
                    }
                }

                return false;
            });
        }
        if ($categoryId) {
            $rows = $rows->where('category_id', $categoryId);
        }
        if ($brandId) {
            $rows = $rows->where('brand_id', $brandId);
        }
        if ($status) {
            $rows = $rows->where('stock_status', $status);
        }
        if ($tracking) {
            $rows = $rows->where('tracking_mode', $tracking);
        }

        $rows = $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $totalCount = $rows->count();

        $limit = max($limit, 1);
        $offset = max($offset, 0);

        return $rows->slice($offset, $limit)->map(function ($r) use ($totalCount) {
            unset($r['track_stock'], $r['tracking_mode']);
            $r['total_count'] = $totalCount;

            return $r;
        })->values()->all();
    }

    /** inv_list_movements */
    public function listMovements(
        ?string $callerId,
        string $shopId,
        ?string $productId,
        ?string $txnType,
        ?string $from,
        ?string $to,
        ?string $search,
        int $limit = 50,
        int $offset = 0
    ): array {
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }

        $query = InventoryLedger::query()
            ->join('products', 'products.id', '=', 'inventory_ledger.product_id')
            ->where('inventory_ledger.shop_id', $shopId);

        if ($productId) {
            $query->where('inventory_ledger.product_id', $productId);
        }
        if ($txnType) {
            $query->where('inventory_ledger.txn_type', $txnType);
        }
        if ($from) {
            $query->where('inventory_ledger.created_at', '>=', $from);
        }
        if ($to) {
            $query->where('inventory_ledger.created_at', '<=', $to);
        }
        if ($search) {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('products.name', 'like', $like)->orWhere('products.product_code', 'like', $like);
            });
        }

        $totalCount = (clone $query)->count();

        $limit = max($limit, 1);
        $offset = max($offset, 0);

        $rows = $query
            ->orderByDesc('inventory_ledger.created_at')
            ->orderByDesc('inventory_ledger.id')
            ->limit($limit)
            ->offset($offset)
            ->get([
                'inventory_ledger.id', 'inventory_ledger.created_at', 'inventory_ledger.product_id',
                'products.product_code', 'products.name as product_name',
                'inventory_ledger.txn_type', 'inventory_ledger.reference_type', 'inventory_ledger.reference_id',
                'inventory_ledger.quantity_in', 'inventory_ledger.quantity_out', 'inventory_ledger.running_balance',
                'inventory_ledger.unit_cost', 'inventory_ledger.total_cost', 'inventory_ledger.notes',
                'inventory_ledger.created_by',
            ]);

        return $rows->map(function ($r) use ($totalCount) {
            $arr = (array) $r->getAttributes();
            $arr['total_count'] = $totalCount;

            return $arr;
        })->all();
    }

    /** inv_stock_valuation */
    public function stockValuation(?string $callerId, string $shopId): array
    {
        if (! $callerId || ! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }

        $rows = $this->currentStockRows($shopId);

        $totalUnits = $rows->sum('available_stock');
        $totalValue = $rows->sum(fn ($r) => $r['available_stock'] * $r['avg_unit_cost']);
        $productCount = $rows->count();

        return [
            'total_units' => round($totalUnits, 3),
            'total_value' => round($totalValue, 2),
            'product_count' => $productCount,
        ];
    }
}
