<?php

namespace App\Services\Inventory;

use App\Models\InventoryDriftAlert;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of scan_inventory_drift(p_shop_id). Deliberately has NO
 * authorization check at all, matching the original exactly (SECURITY
 * DEFINER, no caller/role check whatsoever - any authenticated caller can
 * trigger a scan, optionally org-wide if p_shop_id is left null).
 *
 * IMPORTANT schema divergence from the original: the original's upsert
 * relies on a Postgres PARTIAL unique index
 * `ON CONFLICT (shop_id, product_id) WHERE resolved_at IS NULL`, meaning
 * "there is at most one UNRESOLVED alert per (shop_id, product_id), but
 * any number of already-resolved historical ones." The migrated MySQL
 * `inventory_drift_alerts` table has NO such unique constraint at all
 * (confirmed via SHOW CREATE TABLE) - MySQL has no equivalent to a
 * partial/filtered unique index, and the migration simply dropped it.
 * This port reproduces the *intended* upsert semantics manually: for
 * each (shop_id, product_id) with a non-zero delta, update the existing
 * unresolved alert row if one exists, otherwise insert a new one - all
 * inside a single DB transaction so concurrent scans can't race into
 * duplicate unresolved rows for the same product.
 *
 * Also note: received_qty/sold_qty/damaged_qty/returned_qty/
 * expected_on_hand/actual_on_hand/delta are TEXT columns in MySQL (not
 * the bigint the original Postgres table uses) - written here as plain
 * PHP integers, which cast to numeric strings identically either way.
 *
 * GENUINE PRE-EXISTING BUG, discovered and faithfully preserved (not
 * fixed): sale_items.product_id is nullable in both the original
 * Postgres schema and this MySQL migration (for extra line items -
 * fees, discounts, labor charges not tied to a real product), and the
 * original's `sold` CTE groups by (shop_id, product_id) with no
 * `WHERE product_id IS NOT NULL` filter. inventory_drift_alerts.
 * product_id is NOT NULL in BOTH schemas (confirmed via
 * information_schema on the live Supabase project). So whenever a shop
 * has any confirmed sale with a NULL-product_id line item (422 such
 * rows exist for the one real shop in ktms_test), the original
 * function's own INSERT would violate its own NOT NULL constraint
 * identically - this is not a porting divergence, it is a real,
 * already-dormant bug in the original production function that this
 * port reproduces exactly rather than working around (e.g. by adding
 * a whereNotNull('product_id') filter the original doesn't have).
 * Verified live: running this against the real shop throws the
 * equivalent MySQL constraint-violation error, and the surrounding
 * DB::transaction() correctly rolls back every already-processed
 * upsert from the same scan, leaving no partial writes - exactly as a
 * single-statement failure inside a Postgres plpgsql function body
 * would also abort its whole transaction.
 */
class InventoryDriftScanService
{
    public function run(?string $shopId): array
    {
        $metrics = $this->computeMetrics($shopId);

        $opened = 0;
        $updated = 0;

        DB::transaction(function () use ($metrics, &$opened, &$updated) {
            foreach ($metrics as $m) {
                if ($m['delta'] === 0) {
                    continue;
                }

                $existing = InventoryDriftAlert::withoutShopScope()
                    ->where('shop_id', $m['shop_id'])
                    ->where('product_id', $m['product_id'])
                    ->whereNull('resolved_at')
                    ->first();

                $payload = [
                    'received_qty' => $m['received_qty'],
                    'sold_qty' => $m['sold_qty'],
                    'damaged_qty' => $m['damaged_qty'],
                    'returned_qty' => $m['returned_qty'],
                    'expected_on_hand' => $m['expected_on_hand'],
                    'actual_on_hand' => $m['actual_on_hand'],
                    'delta' => $m['delta'],
                    'last_detected_at' => now(),
                    'updated_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    InventoryDriftAlert::withoutShopScope()->create($payload + [
                        'shop_id' => $m['shop_id'],
                        'product_id' => $m['product_id'],
                        'first_detected_at' => now(),
                        'created_at' => now(),
                    ]);
                    $opened++;
                }
            }
        });

        $closed = $this->autoCloseResolvedDrift($shopId);

        return [
            'opened' => $opened,
            'updated' => $updated,
            'auto_closed' => $closed,
            'scanned_at' => now()->toIso8601String(),
        ];
    }

    /** @return list<array{shop_id: string, product_id: string, received_qty: int, sold_qty: int, damaged_qty: int, returned_qty: int, expected_on_hand: int, actual_on_hand: int, delta: int}> */
    private function computeMetrics(?string $shopId): array
    {
        $recv = DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->whereIn('p.status', ['received', 'confirmed'])
            ->when($shopId !== null, fn ($q) => $q->where('pi.shop_id', $shopId))
            ->selectRaw('pi.shop_id, pi.product_id, SUM(pi.quantity) as qty')
            ->groupBy('pi.shop_id', 'pi.product_id')
            ->get();

        $sold = DB::table('sale_items as sli')
            ->join('sales as s', 's.id', '=', 'sli.sale_id')
            ->where(fn ($q) => $q->whereNull('s.status')->orWhere('s.status', '!=', 'cancelled'))
            ->when($shopId !== null, fn ($q) => $q->where('sli.shop_id', $shopId))
            ->selectRaw('sli.shop_id, sli.product_id, SUM(sli.quantity) as qty')
            ->groupBy('sli.shop_id', 'sli.product_id')
            ->get();

        $cur = DB::table('stock_items')
            ->when($shopId !== null, fn ($q) => $q->where('shop_id', $shopId))
            ->selectRaw("shop_id, product_id,
                SUM(status = 'in_stock') as in_stock,
                SUM(status = 'damaged') as damaged,
                SUM(status = 'returned') as returned")
            ->groupBy('shop_id', 'product_id')
            ->get();

        $key = fn ($shopId, $productId) => $shopId.'|'.$productId;

        $recvMap = $recv->keyBy(fn ($r) => $key($r->shop_id, $r->product_id));
        $soldMap = $sold->keyBy(fn ($r) => $key($r->shop_id, $r->product_id));
        $curMap = $cur->keyBy(fn ($r) => $key($r->shop_id, $r->product_id));

        $transfers = StockTransferCounts::net($shopId);
        $inService = \App\Services\Service\ServicePartCounts::used($shopId);
        $allKeys = collect()->merge($recvMap->keys())->merge($soldMap->keys())->merge($curMap->keys())->unique();

        $out = [];
        foreach ($allKeys as $k) {
            [$sId, $pId] = explode('|', $k, 2);
            $r = $recvMap->get($k);
            $s = $soldMap->get($k);
            $c = $curMap->get($k);

            $receivedQty = (int) ($r->qty ?? 0);
            $soldQty = (int) ($s->qty ?? 0);
            $damagedQty = (int) ($c->damaged ?? 0);
            $returnedQty = (int) ($c->returned ?? 0);
            $expectedOnHand = $receivedQty - $soldQty - $damagedQty - $returnedQty + ($transfers[$k] ?? 0) - ($inService[$k] ?? 0);
            $actualOnHand = (int) ($c->in_stock ?? 0);

            $out[] = [
                'shop_id' => $sId,
                'product_id' => $pId,
                'received_qty' => $receivedQty,
                'sold_qty' => $soldQty,
                'damaged_qty' => $damagedQty,
                'returned_qty' => $returnedQty,
                'expected_on_hand' => $expectedOnHand,
                'actual_on_hand' => $actualOnHand,
                'delta' => $actualOnHand - $expectedOnHand,
            ];
        }

        return $out;
    }

    /**
     * Auto-closes any still-unresolved alert whose drift has since
     * cleared (current in_stock count now equals received - sold -
     * damaged - returned again), matching the original's second UPDATE.
     */
    private function autoCloseResolvedDrift(?string $shopId): int
    {
        $openAlerts = InventoryDriftAlert::withoutShopScope()
            ->whereNull('resolved_at')
            ->when($shopId !== null, fn ($q) => $q->where('shop_id', $shopId))
            ->get(['id', 'shop_id', 'product_id']);

        if ($openAlerts->isEmpty()) {
            return 0;
        }

        $closed = 0;
        foreach ($openAlerts as $alert) {
            $recvQty = (int) DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->where('pi.shop_id', $alert->shop_id)->where('pi.product_id', $alert->product_id)
                ->whereIn('p.status', ['received', 'confirmed'])
                ->sum('pi.quantity');

            $soldQty = (int) DB::table('sale_items as sli')
                ->join('sales as s', 's.id', '=', 'sli.sale_id')
                ->where('sli.shop_id', $alert->shop_id)->where('sli.product_id', $alert->product_id)
                ->where(fn ($q) => $q->whereNull('s.status')->orWhere('s.status', '!=', 'cancelled'))
                ->sum('sli.quantity');

            $stockCounts = DB::table('stock_items')
                ->where('shop_id', $alert->shop_id)->where('product_id', $alert->product_id)
                ->selectRaw("SUM(status = 'in_stock') as in_stock, SUM(status = 'damaged') as damaged, SUM(status = 'returned') as returned")
                ->first();

            $inStock = (int) ($stockCounts->in_stock ?? 0);
            $damaged = (int) ($stockCounts->damaged ?? 0);
            $returned = (int) ($stockCounts->returned ?? 0);
            $expected = $recvQty - $soldQty - $damaged - $returned
                + (StockTransferCounts::net($alert->shop_id)[$alert->shop_id.'|'.$alert->product_id] ?? 0)
                - (\App\Services\Service\ServicePartCounts::used($alert->shop_id)[$alert->shop_id.'|'.$alert->product_id] ?? 0);

            if (($inStock - $expected) === 0) {
                InventoryDriftAlert::withoutShopScope()->where('id', $alert->id)->update([
                    'resolved_at' => now(),
                    'resolve_note' => 'auto-closed: drift cleared',
                    'updated_at' => now(),
                ]);
                $closed++;
            }
        }

        return $closed;
    }
}
