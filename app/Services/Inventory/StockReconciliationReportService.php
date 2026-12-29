<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;

/**
 * Faithful port of stock_reconciliation_report(p_shop_id). Deliberately
 * has NO authorization check at all, matching the original exactly
 * (SECURITY DEFINER, STABLE, no caller/role check whatsoever - any
 * authenticated caller can pull any shop's reconciliation by id).
 *
 * Built on raw DB::table() query-builder calls (not Eloquent models) to
 * avoid the ShopScope global-scope pitfall entirely, since this RPC
 * takes an explicit p_shop_id that need not match the caller's own
 * active shop.
 *
 * expected_stock = received - sold - damaged - returned (purchase-items
 * quantity received vs. stock-item-count sold/damaged/returned, NOT
 * joined to each other - two independent counting systems in the
 * original schema, reproduced as-is). variance = current_stock -
 * expected_stock. Only products with at least one row in any of the
 * five source sets (received/sold/damaged/returned/currently-in-stock)
 * appear at all - a product with zero purchases, zero sales and zero
 * stock items is silently omitted, matching the original's UNION-based
 * product-id universe.
 */
class StockReconciliationReportService
{
    public function run(string $shopId): array
    {
        $recv = DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->where('pi.shop_id', $shopId)
            ->whereIn('p.status', ['received', 'confirmed'])
            ->selectRaw('pi.product_id, SUM(pi.quantity) as qty')
            ->groupBy('pi.product_id')
            ->pluck('qty', 'product_id');

        $sold = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('si.shop_id', $shopId)
            ->where(fn ($q) => $q->whereNull('s.status')->orWhere('s.status', '!=', 'cancelled'))
            ->selectRaw('si.product_id, SUM(si.quantity) as qty')
            ->groupBy('si.product_id')
            ->pluck('qty', 'product_id');

        $cur = DB::table('stock_items')->where('shop_id', $shopId)->where('status', 'in_stock')
            ->selectRaw('product_id, COUNT(*) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        $dmg = DB::table('stock_items')->where('shop_id', $shopId)->where('status', 'damaged')
            ->selectRaw('product_id, COUNT(*) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        $ret = DB::table('stock_items')->where('shop_id', $shopId)->where('status', 'returned')
            ->selectRaw('product_id, COUNT(*) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        $transfers = [];
        foreach (StockTransferCounts::net($shopId) as $key => $qty) {
            $transfers[explode('|', $key, 2)[1]] = $qty;
        }

        $inService = [];
        foreach (\App\Services\Service\ServicePartCounts::used($shopId) as $key => $qty) {
            $inService[explode('|', $key, 2)[1]] = $qty;
        }

        $productIds = collect()
            ->merge($recv->keys())->merge($sold->keys())->merge($cur->keys())
            ->merge($dmg->keys())->merge($ret->keys())->merge(array_keys($transfers))
            ->unique()->values();

        if ($productIds->isEmpty()) {
            return [];
        }

        $products = DB::table('products as pr')
            ->leftJoin('brands as b', 'b.id', '=', 'pr.brand_id')
            ->leftJoin('categories as c', 'c.id', '=', 'pr.category_id')
            ->where('pr.shop_id', $shopId)
            ->whereIn('pr.id', $productIds->all())
            ->selectRaw('pr.id, pr.name, pr.model, pr.track_type, b.name as brand_name, c.name as category_name')
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($productIds as $pid) {
            $pr = $products->get($pid);
            if ($pr === null) {
                // Product doesn't belong to this shop (or was deleted) -
                // the original's inner JOIN to products WHERE pr.shop_id =
                // p_shop_id excludes it too.
                continue;
            }

            $receivedQty = (int) ($recv[$pid] ?? 0);
            $soldQty = (int) ($sold[$pid] ?? 0);
            $damagedQty = (int) ($dmg[$pid] ?? 0);
            $returnedQty = (int) ($ret[$pid] ?? 0);
            $currentStock = (int) ($cur[$pid] ?? 0);
            $transferQty = $transfers[$pid] ?? 0;
            $expectedStock = $receivedQty - $soldQty - $damagedQty - $returnedQty + $transferQty - ($inService[$pid] ?? 0);
            $variance = $currentStock - $expectedStock;

            $rows[] = [
                'product_id' => $pr->id,
                'product_name' => $pr->name,
                'product_model' => $pr->model,
                'track_type' => $pr->track_type,
                'brand_name' => $pr->brand_name,
                'category_name' => $pr->category_name,
                'received_qty' => $receivedQty,
                'sold_qty' => $soldQty,
                'damaged_qty' => $damagedQty,
                'returned_qty' => $returnedQty,
                'transfer_qty' => $transferQty,
                'current_stock' => $currentStock,
                'expected_stock' => $expectedStock,
                'variance' => $variance,
            ];
        }

        usort($rows, function ($a, $b) {
            $cmp = abs($b['variance']) <=> abs($a['variance']);

            return $cmp !== 0 ? $cmp : strcmp((string) $a['product_name'], (string) $b['product_name']);
        });

        return $rows;
    }
}
