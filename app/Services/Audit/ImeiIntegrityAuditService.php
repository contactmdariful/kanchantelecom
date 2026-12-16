<?php

namespace App\Services\Audit;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Services\Authz;

/**
 * Faithful port of audit_imei_integrity() and search_imei_diagnostics(_imei).
 *
 * audit_imei_integrity scans every stock_item in the caller's active
 * shop, flags a fixed set of integrity issues (duplicate IMEIs,
 * missing/mismatched variant links, malformed IMEI strings,
 * status/sale inconsistencies), and suggests an action per row.
 * search_imei_diagnostics runs the same audit and returns the rows
 * (plus live product/variant/purchase/sale joins) matching one IMEI.
 */
class ImeiIntegrityAuditService
{
    private const AUTO_FIXABLE = [
        'missing_variant_id', 'missing_color', 'archived_variant_link',
        'color_mismatch_with_variant', 'imei_with_whitespace',
        'status_in_stock_but_has_active_sale', 'status_sold_but_sale_cancelled',
        'status_sold_but_no_sale_id',
    ];

    public function audit(?string $callerId): array
    {
        if (! $callerId || ! Authz::isManager($callerId)) {
            abort(403, 'Only managers can run IMEI audit');
        }
        $shopId = Authz::assertActiveShop($callerId);

        $stockItems = StockItem::where('shop_id', $shopId)->get();
        $products = Product::where('shop_id', $shopId)->get()->keyBy('id');
        $variants = ProductVariant::where('shop_id', $shopId)->get()->keyBy('id');

        // Variants grouped by product_id for the "expected_variant_id" lookup.
        $variantsByProduct = $variants->groupBy('product_id');

        // Duplicate-IMEI detection across the whole scoped set.
        $imeiCounts = [];
        foreach ($stockItems as $si) {
            foreach ([$si->imei1, $si->imei2] as $imei) {
                if ($imei !== null && $imei !== '') {
                    $imeiCounts[$imei] = ($imeiCounts[$imei] ?? 0) + 1;
                }
            }
        }
        $dupStockItemIds = [];
        foreach ($stockItems as $si) {
            foreach ([$si->imei1, $si->imei2] as $imei) {
                if ($imei !== null && $imei !== '' && ($imeiCounts[$imei] ?? 0) > 1) {
                    $dupStockItemIds[$si->id] = true;
                }
            }
        }

        // Active (non-cancelled) sale links, scoped to this shop.
        $soldLinks = []; // stock_item_id => sale_id
        $saleItemRows = SaleItem::whereNotNull('stock_item_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.shop_id', $shopId)
            ->where('sales.status', '!=', 'cancelled')
            ->get(['sale_items.stock_item_id', 'sale_items.sale_id']);
        foreach ($saleItemRows as $row) {
            $soldLinks[$row->stock_item_id] = $row->sale_id;
        }

        $salesById = Sale::where('shop_id', $shopId)->get()->keyBy('id');

        $rows = [];
        foreach ($stockItems as $si) {
            $product = $si->product_id ? $products->get($si->product_id) : null;
            $variant = $si->variant_id ? $variants->get($si->variant_id) : null;
            $sale = $si->sale_id ? $salesById->get($si->sale_id) : null;
            $saleIsCancelled = $sale && $sale->status === 'cancelled';
            $activeSaleLink = $soldLinks[$si->id] ?? null;
            $isDuplicate = isset($dupStockItemIds[$si->id]);

            $expectedVariantId = null;
            if ($product && $variant) {
                $candidates = ($variantsByProduct->get($product->id) ?? collect())
                    ->filter(fn ($pv) => $pv->status === 'active'
                        && (string) ($pv->ram ?? '') === (string) ($variant->ram ?? '')
                        && (string) ($pv->storage ?? '') === (string) ($variant->storage ?? '')
                        && mb_strtolower(trim((string) ($pv->color ?? ''))) === mb_strtolower(trim((string) ($si->color ?? '')))
                    )
                    ->sortBy('created_at');
                $expectedVariantId = $candidates->first()?->id;
            }

            $issueTypes = [];

            if (! $si->product_id) {
                $issueTypes[] = 'missing_product_id';
            }
            $trackType = $product?->track_type;
            if ($trackType === 'imei' && ! $si->variant_id) {
                $issueTypes[] = 'missing_variant_id';
            }
            if ($trackType === 'imei' && ($si->color === null || $si->color === '')) {
                $issueTypes[] = 'missing_color';
            }
            if ($variant && $variant->status !== 'active') {
                $issueTypes[] = 'archived_variant_link';
            }
            if ($si->variant_id && ! $variant) {
                $issueTypes[] = 'dangling_variant_link';
            }
            if ($trackType === 'imei' && $variant
                && $variant->color !== null && $variant->color !== ''
                && $si->color !== null && $si->color !== ''
                && mb_strtolower(trim($variant->color)) !== mb_strtolower(trim($si->color))
            ) {
                $issueTypes[] = 'color_mismatch_with_variant';
            }
            if ($si->imei1 !== null && $si->imei1 !== '' && $si->imei1 === $si->imei2) {
                $issueTypes[] = 'imei1_equals_imei2';
            }
            if (($si->imei1 && preg_match('/\s/', $si->imei1)) || ($si->imei2 && preg_match('/\s/', $si->imei2))) {
                $issueTypes[] = 'imei_with_whitespace';
            }
            if ($trackType === 'imei' && $si->imei1 !== null && ! preg_match('/^\d{15}$/', $si->imei1)) {
                $issueTypes[] = 'non_15_digit_imei1';
            }
            if ($trackType === 'imei' && $si->imei2 !== null && $si->imei2 !== '' && ! preg_match('/^\d{15}$/', $si->imei2)) {
                $issueTypes[] = 'non_15_digit_imei2';
            }
            if ($isDuplicate) {
                $issueTypes[] = 'duplicate_imei';
            }
            if ($si->status === 'in_stock' && $activeSaleLink !== null) {
                $issueTypes[] = 'status_in_stock_but_has_active_sale';
            }
            if ($si->status === 'sold' && ! $si->sale_id) {
                $issueTypes[] = 'status_sold_but_no_sale_id';
            }
            if ($si->status === 'sold' && $saleIsCancelled) {
                $issueTypes[] = 'status_sold_but_sale_cancelled';
            }

            if (empty($issueTypes)) {
                continue;
            }

            $autoFixable = empty(array_diff($issueTypes, self::AUTO_FIXABLE));

            $suggestedAction = match (true) {
                in_array('duplicate_imei', $issueTypes, true) => 'manual_review',
                in_array('imei1_equals_imei2', $issueTypes, true) => 'manual_review',
                in_array('non_15_digit_imei1', $issueTypes, true) || in_array('non_15_digit_imei2', $issueTypes, true) => 'manual_review',
                in_array('missing_product_id', $issueTypes, true) => 'manual_review',
                in_array('color_mismatch_with_variant', $issueTypes, true) => 'relink_variant_to_color',
                in_array('archived_variant_link', $issueTypes, true) => 'relink_variant_to_active',
                in_array('missing_variant_id', $issueTypes, true) => 'restore_color_variant',
                in_array('missing_color', $issueTypes, true) => 'manual_review',
                in_array('status_in_stock_but_has_active_sale', $issueTypes, true) => 'mark_as_sold',
                in_array('status_sold_but_sale_cancelled', $issueTypes, true) => 'restore_to_in_stock',
                in_array('status_sold_but_no_sale_id', $issueTypes, true) => 'attach_sale_id_or_review',
                in_array('imei_with_whitespace', $issueTypes, true) => 'trim_imei',
                default => 'no_action',
            };

            $rows[] = [
                'stock_item_id' => $si->id,
                'imei1' => $si->imei1,
                'imei2' => $si->imei2,
                'product_id' => $si->product_id,
                'product_name' => $product?->name,
                'track_type' => $trackType,
                'current_variant_id' => $si->variant_id,
                'current_variant_color' => $variant?->color,
                'current_variant_ram' => $variant?->ram,
                'current_variant_storage' => $variant?->storage,
                'current_variant_status' => $variant?->status,
                'unit_color' => $si->color,
                'current_status' => $si->status,
                'sale_id' => $si->sale_id,
                'purchase_id' => $si->purchase_id,
                'expected_variant_id' => $expectedVariantId,
                'issue_types' => $issueTypes,
                'auto_fixable' => $autoFixable,
                'suggested_action' => $suggestedAction,
                '_product_name_sort' => $product?->name,
            ];
        }

        usort($rows, fn ($a, $b) => strcmp((string) $a['_product_name_sort'], (string) $b['_product_name_sort']));
        foreach ($rows as &$r) {
            unset($r['_product_name_sort']);
        }

        return [
            'summary' => [
                'shop_id' => $shopId,
                'total_stock_items' => $stockItems->count(),
                'broken_count' => count($rows),
                'generated_at' => now()->toISOString(),
            ],
            'rows' => $rows,
        ];
    }

    public function searchImei(?string $callerId, ?string $imei): array
    {
        if (! $callerId || ! Authz::isManager($callerId)) {
            abort(403, 'Only managers can run IMEI diagnostics');
        }

        $normalized = preg_replace('/[\s\x00-\x1F\x7F]/', '', (string) $imei);
        if ($normalized === '') {
            return ['query' => $imei, 'matches' => []];
        }

        $audit = $this->audit($callerId);
        $auditByStockItemId = collect($audit['rows'])->keyBy('stock_item_id');

        $stockItems = StockItem::where('imei1', $normalized)->orWhere('imei2', $normalized)->get();

        $matches = [];
        foreach ($stockItems as $si) {
            $matches[] = [
                'stock_item' => $si->toArray(),
                'product' => $si->product_id ? Product::find($si->product_id)?->toArray() : null,
                'variant' => $si->variant_id ? \App\Models\ProductVariant::find($si->variant_id)?->toArray() : null,
                'purchase' => $si->purchase_id ? \App\Models\Purchase::find($si->purchase_id)?->toArray() : null,
                'sale' => $si->sale_id ? Sale::find($si->sale_id)?->toArray() : null,
                'audit_row' => $auditByStockItemId->get($si->id),
            ];
        }

        return [
            'query' => $imei,
            'normalized' => $normalized,
            'matches' => $matches,
        ];
    }
}
