<?php

namespace App\Services\Inventory;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\VariantGroup;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of repair_variant_colors_for_product(_product_id uuid, _dry_run boolean DEFAULT true).
 *
 * This is a maintenance/repair tool: for a given product, it walks every distinct
 * (ram, storage) "variant group" that shows up either in existing product_variants
 * rows or in existing variant_groups rows (normalizing NULL ram/storage to '' so
 * e.g. ram=NULL and ram='' are treated as the same group). For each group it finds
 * every distinct "color" that appears across FOUR independent sources:
 *   1. product_variants.color (variants already in this group)
 *   2. stock_items.color (stock units linked to a variant in this group)
 *   3. sale_items' resolved color = COALESCE(stock_item.color, variant.color)
 *   4. stock_movements' resolved color = COALESCE(stock_item.color, variant.color)
 * and, for each color, either reactivates an archived product_variants row, creates
 * a brand-new active one, or leaves an existing active one alone — then relinks any
 * rows in stock_items/purchase_items/sale_items/stock_movements that currently point
 * at a DIFFERENT variant within the same (ram,storage) group but actually belong to
 * this color, over to the correct (canonical) variant id.
 *
 * Authorization: only a manager (Authz::isManager) may run this, matching the
 * original's `is_manager(auth.uid())` check exactly (which itself is scoped to the
 * caller's CURRENT active shop via current_shop_id() — this RPC takes no _shop_id
 * argument at all, relying entirely on is_manager()'s own shop context).
 *
 * dry_run semantics (faithfully reproduced, including a genuine asymmetry): when
 * dry_run=true, NOTHING is written. For a color that already has an existing variant
 * (active or being "reactivated" from archived), the relink counts are STILL
 * estimated via a plain SELECT COUNT(*) against current data, because v_target_id is
 * already known. But for a color that would need a BRAND NEW variant inserted, the
 * original PL/pgSQL sets v_target_id to NULL when dry_run is true (since nothing was
 * actually inserted to get an id from) — and the relink-counting block is gated on
 * "IF v_target_id IS NOT NULL", so a dry-run preview of a to-be-inserted color never
 * previews its relink counts (they stay at 0 for that color in the preview). This is
 * NOT a bug in this port — it is the original function's own behavior, reproduced
 * exactly, not "fixed" into something more informative.
 *
 * sale_items/stock_movements relink quirk: unlike stock_items and purchase_items
 * (which are relinked by matching THIS color directly), the original's sale_items
 * and stock_movements UPDATE statements have NO color filter at all — they simply
 * resync any sale_item/stock_movement in the group whose variant_id differs from
 * its own linked stock_item's variant_id, unconditionally, every time the per-color
 * loop body runs. This means the exact same (idempotent after the first run)
 * resync operation executes once per color found in the group, not once per group.
 * Reproduced exactly as written, not consolidated into a single per-group pass.
 */
class RepairVariantColorsForProductService
{
    public function run(?string $uid, string $productId, bool $dryRun = true): array
    {
        if (!Authz::isManager($uid)) {
            abort(403, 'Only managers can repair variant colors');
        }

        $colorsReactivated = 0;
        $colorsInserted = 0;
        $stockRelinked = 0;
        $purchaseRelinked = 0;
        $saleRelinked = 0;
        $movementsRelinked = 0;
        $groupsProcessed = 0;
        $preview = [];

        DB::transaction(function () use (
            $productId, $dryRun,
            &$colorsReactivated, &$colorsInserted, &$stockRelinked,
            &$purchaseRelinked, &$saleRelinked, &$movementsRelinked,
            &$groupsProcessed, &$preview, $uid
        ) {
            $product = Product::withoutShopScope()->find($productId);
            $productName = $product->name ?? null;

            foreach ($this->findGroups($productId) as $grp) {
                $groupsProcessed++;
                $ramN = $grp['ram_n'];
                $storageN = $grp['storage_n'];

                $group = VariantGroup::withoutShopScope()
                    ->where('product_id', $productId)
                    ->whereRaw("COALESCE(ram, '') = ?", [$ramN])
                    ->whereRaw("COALESCE(storage, '') = ?", [$storageN])
                    ->orderBy('created_at', 'asc')
                    ->first();

                $canonical = ProductVariant::withoutShopScope()
                    ->where('product_id', $productId)
                    ->whereRaw("COALESCE(ram, '') = ?", [$ramN])
                    ->whereRaw("COALESCE(storage, '') = ?", [$storageN])
                    ->orderByRaw("(status = 'active') DESC")
                    ->orderBy('created_at', 'asc')
                    ->first();

                $variantIds = ProductVariant::withoutShopScope()
                    ->where('product_id', $productId)
                    ->whereRaw("COALESCE(ram, '') = ?", [$ramN])
                    ->whereRaw("COALESCE(storage, '') = ?", [$storageN])
                    ->pluck('id')->all();

                if (!$canonical && !$group) {
                    continue;
                }

                $groupPreview = [
                    'product_id' => $productId,
                    'product_name' => $productName,
                    'ram' => $ramN !== '' ? $ramN : null,
                    'storage' => $storageN !== '' ? $storageN : null,
                    'colors_found' => [],
                    'color_sources' => [],
                    'will_reactivate' => [],
                    'will_insert' => [],
                    'stock_relinks' => 0,
                    'purchase_relinks' => 0,
                    'sale_relinks' => 0,
                    'stock_movement_relinks' => 0,
                ];

                foreach ($this->findColors($productId, $variantIds) as $color) {
                    $groupPreview['colors_found'][] = $color;

                    $groupPreview['color_sources'][] = $this->colorSourceCounts($productId, $variantIds, $color);

                    $existing = ProductVariant::withoutShopScope()
                        ->where('product_id', $productId)
                        ->whereRaw("COALESCE(ram, '') = ?", [$ramN])
                        ->whereRaw("COALESCE(storage, '') = ?", [$storageN])
                        ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [mb_strtolower($color)])
                        ->orderByRaw("(status = 'active') DESC")
                        ->orderBy('created_at', 'asc')
                        ->first();

                    $targetId = null;

                    if (!$existing) {
                        if (!$dryRun) {
                            $createdVariant = ProductVariant::withoutShopScope()->create([
                                'product_id' => $productId,
                                'variant_group_id' => $group?->id ?? $canonical?->variant_group_id,
                                'ram' => $group?->ram ?? $canonical?->ram,
                                'storage' => $group?->storage ?? $canonical?->storage,
                                'color' => $color,
                                'status' => 'active',
                                'is_official' => $group?->is_official ?? $canonical?->is_official ?? true,
                                'sku_suffix' => $group?->sku_suffix ?? $canonical?->sku_suffix,
                                'price_override' => $canonical?->price_override,
                                'purchase_price_override' => $canonical?->purchase_price_override,
                                'version' => $group?->version ?? $canonical?->version,
                                'capacity' => $group?->capacity ?? $canonical?->capacity,
                            ]);
                            $targetId = $createdVariant->id;
                        } else {
                            $targetId = null;
                        }
                        $colorsInserted++;
                        $groupPreview['will_insert'][] = $color;
                    } elseif ($existing->status === 'archived') {
                        if (!$dryRun) {
                            ProductVariant::withoutShopScope()->where('id', $existing->id)->update([
                                'status' => 'active',
                                'variant_group_id' => $group?->id ?? $existing->variant_group_id,
                                'ram' => $group?->ram ?? $existing->ram,
                                'storage' => $group?->storage ?? $existing->storage,
                                'version' => $group?->version ?? $existing->version,
                                'capacity' => $group?->capacity ?? $existing->capacity,
                            ]);
                        }
                        $targetId = $existing->id;
                        $colorsReactivated++;
                        $groupPreview['will_reactivate'][] = $color;
                    } else {
                        $targetId = $existing->id;
                    }

                    if ($targetId !== null) {
                        // stock_items: relink by matching THIS color's own color column.
                        $stockQuery = StockItem::withoutShopScope()
                            ->where('product_id', $productId)
                            ->whereIn('variant_id', $variantIds)
                            ->where('variant_id', '<>', $targetId)
                            ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [mb_strtolower($color)]);
                        if ($dryRun) {
                            $n = (clone $stockQuery)->count();
                        } else {
                            $n = (clone $stockQuery)->count();
                            $stockQuery->update(['variant_id' => $targetId]);
                        }
                        $stockRelinked += $n;
                        $groupPreview['stock_relinks'] += $n;

                        // purchase_items: relink by matching the color of the OLD
                        // (currently-linked) variant, via join on product_variants.
                        $purchaseQuery = PurchaseItem::withoutShopScope()
                            ->join('product_variants as old_pv', 'old_pv.id', '=', 'purchase_items.variant_id')
                            ->where('purchase_items.product_id', $productId)
                            ->whereIn('purchase_items.variant_id', $variantIds)
                            ->where('purchase_items.variant_id', '<>', $targetId)
                            ->whereRaw("LOWER(TRIM(COALESCE(old_pv.color, ''))) = ?", [mb_strtolower($color)]);
                        $n = (clone $purchaseQuery)->count();
                        if (!$dryRun && $n > 0) {
                            PurchaseItem::withoutShopScope()
                                ->whereIn('id', (clone $purchaseQuery)->pluck('purchase_items.id'))
                                ->update(['variant_id' => $targetId]);
                        }
                        $purchaseRelinked += $n;
                        $groupPreview['purchase_relinks'] += $n;

                        // sale_items: NO color filter in the original — resyncs any
                        // sale_item in the group whose variant_id doesn't match its
                        // own linked stock_item's variant_id. Runs once per color
                        // iteration (idempotent after the first), exactly as written.
                        $saleQuery = SaleItem::withoutShopScope()
                            ->join('stock_items as si', 'si.id', '=', 'sale_items.stock_item_id')
                            ->where('sale_items.product_id', $productId)
                            ->whereIn('sale_items.variant_id', $variantIds)
                            ->whereColumn('sale_items.variant_id', '<>', 'si.variant_id');
                        $n = (clone $saleQuery)->count();
                        if (!$dryRun && $n > 0) {
                            $rows = (clone $saleQuery)->select('sale_items.id as sid', 'si.variant_id as new_variant_id')->get();
                            foreach ($rows as $row) {
                                SaleItem::withoutShopScope()->where('id', $row->sid)->update(['variant_id' => $row->new_variant_id]);
                            }
                        }
                        $saleRelinked += $n;
                        $groupPreview['sale_relinks'] += $n;

                        // stock_movements: same no-color-filter resync pattern as sale_items.
                        $movementQuery = StockMovement::withoutShopScope()
                            ->join('stock_items as si', 'si.id', '=', 'stock_movements.stock_item_id')
                            ->where('stock_movements.product_id', $productId)
                            ->whereIn('stock_movements.variant_id', $variantIds)
                            ->whereColumn('stock_movements.variant_id', '<>', 'si.variant_id');
                        $n = (clone $movementQuery)->count();
                        if (!$dryRun && $n > 0) {
                            $rows = (clone $movementQuery)->select('stock_movements.id as sid', 'si.variant_id as new_variant_id')->get();
                            foreach ($rows as $row) {
                                StockMovement::withoutShopScope()->where('id', $row->sid)->update(['variant_id' => $row->new_variant_id]);
                            }
                        }
                        $movementsRelinked += $n;
                        $groupPreview['stock_movement_relinks'] += $n;
                    }
                }

                $preview[] = $groupPreview;
            }

            if (!$dryRun) {
                // No shop_id key here, mirroring the original's own INSERT (which
                // omits shop_id and lets its DB default of current_shop_id() fill
                // it) — AuditLog's BelongsToShop auto-fill does the same thing here.
                AuditLog::create([
                    'user_id' => $uid,
                    'entity_type' => 'product_variant_color_repair',
                    'entity_id' => $productId,
                    'action' => 'repair',
                    'details' => json_encode([
                        'colors_reactivated' => $colorsReactivated,
                        'colors_inserted' => $colorsInserted,
                        'stock_relinked' => $stockRelinked,
                        'purchase_relinked' => $purchaseRelinked,
                        'sale_relinked' => $saleRelinked,
                        'stock_movement_relinked' => $movementsRelinked,
                        'groups_processed' => $groupsProcessed,
                    ]),
                ]);
            }
        });

        return [
            'dry_run' => $dryRun,
            'product_id' => $productId,
            'groups_processed' => $groupsProcessed,
            'colors_reactivated' => $colorsReactivated,
            'colors_inserted' => $colorsInserted,
            'stock_relinked' => $stockRelinked,
            'purchase_relinked' => $purchaseRelinked,
            'sale_relinked' => $saleRelinked,
            'stock_movement_relinked' => $movementsRelinked,
            'preview' => $preview,
        ];
    }

    /**
     * Distinct (ram, storage) pairs (NULL normalized to '') from either existing
     * product_variants rows or existing variant_groups rows for this product,
     * ordered the same way as the original's ORDER BY ram_n, storage_n.
     * The original's MIN(variant_group_id) is not reproduced here since v_grp's
     * own variant_group_id is never actually read later in the function body —
     * only product_id/product_name/ram_n/storage_n are used downstream.
     */
    private function findGroups(string $productId): array
    {
        $fromVariants = ProductVariant::withoutShopScope()
            ->where('product_id', $productId)
            ->selectRaw("COALESCE(ram, '') as ram_n, COALESCE(storage, '') as storage_n")
            ->distinct()->get();

        $fromGroups = VariantGroup::withoutShopScope()
            ->where('product_id', $productId)
            ->selectRaw("COALESCE(ram, '') as ram_n, COALESCE(storage, '') as storage_n")
            ->distinct()->get();

        // NOTE: deliberately NOT using Collection::merge() here — Eloquent's
        // Collection::merge() keys items by the model's primary key, and these
        // rows only ever select raw aggregate columns (no `id`), so every row's
        // getKey() is null and merge() silently collapses/drops them. Iterate
        // both result sets separately instead.
        $pairs = [];
        foreach ($fromVariants as $row) {
            $key = $row->ram_n."\0".$row->storage_n;
            $pairs[$key] = ['ram_n' => $row->ram_n, 'storage_n' => $row->storage_n];
        }
        foreach ($fromGroups as $row) {
            $key = $row->ram_n."\0".$row->storage_n;
            $pairs[$key] = ['ram_n' => $row->ram_n, 'storage_n' => $row->storage_n];
        }

        $pairs = array_values($pairs);
        usort($pairs, fn ($a, $b) => [$a['ram_n'], $a['storage_n']] <=> [$b['ram_n'], $b['storage_n']]);

        return $pairs;
    }

    /**
     * Distinct, non-empty, trimmed color names across the 4 sources, for variant
     * ids belonging to one (ram,storage) group. Mirrors the original's UNION
     * (which already de-duplicates and discards NULLs).
     */
    private function findColors(string $productId, array $variantIds): array
    {
        if (empty($variantIds)) {
            return [];
        }

        $colors = [];

        ProductVariant::withoutShopScope()->whereIn('id', $variantIds)
            ->pluck('color')->each(function ($c) use (&$colors) {
                $c = trim((string) $c);
                if ($c !== '') $colors[$c] = true;
            });

        StockItem::withoutShopScope()->where('product_id', $productId)
            ->whereIn('variant_id', $variantIds)
            ->pluck('color')->each(function ($c) use (&$colors) {
                $c = trim((string) $c);
                if ($c !== '') $colors[$c] = true;
            });

        SaleItem::withoutShopScope()
            ->leftJoin('stock_items as si', 'si.id', '=', 'sale_items.stock_item_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', DB::raw('COALESCE(si.variant_id, sale_items.variant_id)'))
            ->where('sale_items.product_id', $productId)
            ->whereIn(DB::raw('COALESCE(si.variant_id, sale_items.variant_id)'), $variantIds)
            ->selectRaw('COALESCE(si.color, pv.color) as color_name')
            ->get()->pluck('color_name')->each(function ($c) use (&$colors) {
                $c = trim((string) $c);
                if ($c !== '') $colors[$c] = true;
            });

        StockMovement::withoutShopScope()
            ->leftJoin('stock_items as si', 'si.id', '=', 'stock_movements.stock_item_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', DB::raw('COALESCE(si.variant_id, stock_movements.variant_id)'))
            ->where('stock_movements.product_id', $productId)
            ->whereIn(DB::raw('COALESCE(si.variant_id, stock_movements.variant_id)'), $variantIds)
            ->selectRaw('COALESCE(si.color, pv.color) as color_name')
            ->get()->pluck('color_name')->each(function ($c) use (&$colors) {
                $c = trim((string) $c);
                if ($c !== '') $colors[$c] = true;
            });

        $list = array_keys($colors);
        sort($list);
        return $list;
    }

    /**
     * Per-color breakdown mirroring v_source_details: counts of product_variants,
     * stock_items, purchase_items (summed quantity), sale_items (summed quantity),
     * and stock_movements (summed quantity) that already carry this exact color
     * (case-insensitive/trimmed) within this group's variant ids.
     */
    private function colorSourceCounts(string $productId, array $variantIds, string $color): array
    {
        $lc = mb_strtolower($color);

        $productVariants = ProductVariant::withoutShopScope()
            ->whereIn('id', $variantIds)
            ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [$lc])
            ->count();

        $stockItems = StockItem::withoutShopScope()
            ->where('product_id', $productId)
            ->whereIn('variant_id', $variantIds)
            ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = ?", [$lc])
            ->count();

        $purchaseItems = (int) PurchaseItem::withoutShopScope()
            ->join('product_variants as pv', 'pv.id', '=', 'purchase_items.variant_id')
            ->where('purchase_items.product_id', $productId)
            ->whereIn('purchase_items.variant_id', $variantIds)
            ->whereRaw("LOWER(TRIM(COALESCE(pv.color, ''))) = ?", [$lc])
            ->sum('purchase_items.quantity');

        $saleItems = (int) SaleItem::withoutShopScope()
            ->leftJoin('stock_items as si', 'si.id', '=', 'sale_items.stock_item_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', DB::raw('COALESCE(si.variant_id, sale_items.variant_id)'))
            ->where('sale_items.product_id', $productId)
            ->whereIn(DB::raw('COALESCE(si.variant_id, sale_items.variant_id)'), $variantIds)
            ->whereRaw("LOWER(TRIM(COALESCE(si.color, pv.color, ''))) = ?", [$lc])
            ->sum('sale_items.quantity');

        $stockMovements = (int) StockMovement::withoutShopScope()
            ->leftJoin('stock_items as si', 'si.id', '=', 'stock_movements.stock_item_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', DB::raw('COALESCE(si.variant_id, stock_movements.variant_id)'))
            ->where('stock_movements.product_id', $productId)
            ->whereIn(DB::raw('COALESCE(si.variant_id, stock_movements.variant_id)'), $variantIds)
            ->whereRaw("LOWER(TRIM(COALESCE(si.color, pv.color, ''))) = ?", [$lc])
            ->sum('stock_movements.quantity');

        return [
            'color' => $color,
            'product_variants' => $productVariants,
            'stock_items' => $stockItems,
            'purchase_items' => $purchaseItems,
            'sale_items' => $saleItems,
            'stock_movements' => $stockMovements,
        ];
    }
}
