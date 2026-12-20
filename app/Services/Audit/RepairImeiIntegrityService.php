<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\ProductVariant;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Services\Authz;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of repair_imei_integrity(_dry_run boolean DEFAULT true,
 * _stock_item_ids uuid[] DEFAULT NULL). Requires is_manager(). Runs
 * audit_imei_integrity() (already ported as ImeiIntegrityAuditService)
 * and, for each row that is auto_fixable and has a product_id, applies
 * up to three INDEPENDENT fixes (all can fire on the same row, except
 * the three "status_*" issues which are mutually exclusive among
 * themselves, exactly like the original's IF/ELSIF/ELSIF):
 *
 *   1. imei_with_whitespace -> strip whitespace/control chars from
 *      imei1/imei2 (always independent of the others).
 *   2. status_sold_but_sale_cancelled -> revert to in_stock, clear
 *      sale_id; OR status_in_stock_but_has_active_sale -> mark sold
 *      and attach the active sale's id; OR status_sold_but_no_sale_id
 *      -> attach the first sale_items row's sale_id if one exists,
 *      else flag for manual review. Mutually exclusive (elsif chain).
 *   3. suggested_action in (relink_variant_to_color,
 *      relink_variant_to_active, restore_color_variant) -> look up a
 *      matching active product_variants row by (product_id, ram,
 *      storage, color) and relink stock_items/sale_items/
 *      stock_movements to it. A null unit_color sends the row straight
 *      to manual_review and - like the original's CONTINUE - skips it
 *      entirely from the "applied actions" list for that iteration.
 *
 * Deliberately NOT reset per iteration: $targetVariantId. The original
 * Postgres function declares v_target_variant ONCE outside the loop and
 * only reassigns it inside the relink branch - so for a row whose
 * suggested_action is not a relink action, the "actions" entry's
 * target_variant_id silently carries over whatever value was left by
 * the MOST RECENT relink row processed before it. This is a genuine
 * state-leak bug in the original, reproduced here exactly rather than
 * "fixed" (per the project's standing preserve-behavior-exactly rule).
 *
 * v_color_restores (color_variant_restores in the response) is declared
 * in the original but never incremented anywhere in its body - dead
 * code, also preserved: it is always 0 here too.
 *
 * In dry-run mode (the default), no writes happen and no audit_logs
 * entry is created - only the original's exact dry-run counting
 * quirk is reproduced: a relink row counts toward variant_relinks even
 * when no matching variant is found, as long as it's a dry run (the
 * original's `ELSIF _dry_run THEN v_relinks := v_relinks + 1;` branch).
 */
class RepairImeiIntegrityService
{
    public function run(?string $uid, bool $dryRun = true, ?array $stockItemIds = null): array
    {
        if (! $uid || ! Authz::isManager($uid)) {
            abort(403, 'Only managers can repair IMEI data');
        }
        $shopId = Authz::assertActiveShop($uid);

        $audit = app(ImeiIntegrityAuditService::class)->audit($uid);

        $relinks = 0;
        $colorRestores = 0;
        $statusFixes = 0;
        $imeiTrims = 0;
        $manualReview = [];
        $applied = [];
        $targetVariantId = null; // deliberately NOT reset per row - see docblock

        foreach ($audit['rows'] as $row) {
            $sid = $row['stock_item_id'];
            $pid = $row['product_id'] ?: null;
            $action = $row['suggested_action'];
            $issueTypes = $row['issue_types'];

            if ($stockItemIds !== null && ! in_array($sid, $stockItemIds, true)) {
                continue;
            }
            if (! $row['auto_fixable']) {
                $manualReview[] = $row;
                continue;
            }
            if ($pid === null) {
                $manualReview[] = $row;
                continue;
            }

            $unitColor = $row['unit_color'] !== '' ? $row['unit_color'] : null;
            $ram = $row['current_variant_ram'] ?? '';
            $storage = $row['current_variant_storage'] ?? '';

            if (in_array('imei_with_whitespace', $issueTypes, true)) {
                if (! $dryRun) {
                    $clean = fn (?string $v) => $v === null ? null : preg_replace('/[\s\x00-\x1F\x7F]/', '', $v);
                    StockItem::withoutShopScope()->where('id', $sid)->where('shop_id', $shopId)->update([
                        'imei1' => $clean($row['imei1']) ?? '',
                        'imei2' => $clean($row['imei2']) ?? '',
                    ]);
                }
                $imeiTrims++;
            }

            if (in_array('status_sold_but_sale_cancelled', $issueTypes, true)) {
                if (! $dryRun) {
                    StockItem::withoutShopScope()->where('id', $sid)->where('shop_id', $shopId)
                        ->update(['status' => 'in_stock', 'sale_id' => null]);
                }
                $statusFixes++;
            } elseif (in_array('status_in_stock_but_has_active_sale', $issueTypes, true)) {
                if (! $dryRun) {
                    $activeSaleId = DB::table('sale_items as s')
                        ->join('sales as sl', 'sl.id', '=', 's.sale_id')
                        ->where('s.stock_item_id', $sid)
                        ->where('sl.status', '!=', 'cancelled')
                        ->value('s.sale_id');
                    StockItem::withoutShopScope()->where('id', $sid)->where('shop_id', $shopId)
                        ->update(['status' => 'sold', 'sale_id' => $activeSaleId]);
                }
                $statusFixes++;
            } elseif (in_array('status_sold_but_no_sale_id', $issueTypes, true)) {
                $anySaleId = DB::table('sale_items')->where('stock_item_id', $sid)->value('sale_id');
                if ($anySaleId !== null) {
                    if (! $dryRun) {
                        StockItem::withoutShopScope()->where('id', $sid)->where('shop_id', $shopId)
                            ->update(['sale_id' => $anySaleId]);
                    }
                    $statusFixes++;
                } else {
                    $manualReview[] = $row;
                }
            }

            if (in_array($action, ['relink_variant_to_color', 'relink_variant_to_active', 'restore_color_variant'], true)) {
                if ($unitColor === null) {
                    $manualReview[] = $row;
                    continue;
                }

                $targetVariantId = ProductVariant::withoutShopScope()
                    ->where('product_id', $pid)
                    ->where('status', 'active')
                    ->whereRaw("COALESCE(ram, '') = ?", [$ram])
                    ->whereRaw("COALESCE(storage, '') = ?", [$storage])
                    ->whereRaw("LOWER(TRIM(COALESCE(color, ''))) = LOWER(TRIM(?))", [$unitColor])
                    ->orderBy('created_at')
                    ->value('id');

                if ($targetVariantId !== null) {
                    if (! $dryRun) {
                        StockItem::withoutShopScope()->where('id', $sid)->where('shop_id', $shopId)
                            ->update(['variant_id' => $targetVariantId]);
                        SaleItem::withoutShopScope()->where('stock_item_id', $sid)->update(['variant_id' => $targetVariantId]);
                        StockMovement::withoutShopScope()->where('stock_item_id', $sid)->update(['variant_id' => $targetVariantId]);
                    }
                    $relinks++;
                } elseif ($dryRun) {
                    $relinks++;
                } else {
                    $manualReview[] = $row;
                }
            }

            $applied[] = [
                'stock_item_id' => $sid,
                'action' => $action,
                'target_variant_id' => $targetVariantId,
            ];
        }

        $payload = [
            'dry_run' => $dryRun,
            'shop_id' => $shopId,
            'applied' => [
                'variant_relinks' => $relinks,
                'color_variant_restores' => $colorRestores,
                'status_fixes' => $statusFixes,
                'imei_trims' => $imeiTrims,
            ],
            'manual_review' => $manualReview,
            'actions' => $applied,
            'summary' => $audit['summary'],
        ];

        if (! $dryRun) {
            AuditLog::create([
                'user_id' => $uid,
                'entity_type' => 'imei_repair',
                'entity_id' => null,
                'action' => 'repair',
                'details' => $payload,
            ]);
        }

        return $payload;
    }
}
