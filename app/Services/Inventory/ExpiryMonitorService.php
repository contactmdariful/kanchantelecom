<?php

namespace App\Services\Inventory;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Services\Authz;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of get_expiry_monitor and get_expiry_monitor_summary,
 * both built on the Postgres view v_batch_expiry_status: active
 * inventory_batches with an expiry_date, for has_expiry products
 * only, with a computed fresh/nearing_expiry/return_now/expired
 * status based on days remaining vs. per-product (falling back to
 * per-shop-settings, falling back to a hardcoded default) alert/
 * return-window day counts.
 */
class ExpiryMonitorService
{
    private function authorize(?string $callerId, string $shopId): void
    {
        if (! $callerId) {
            abort(403, 'not authenticated');
        }
        if (! (Authz::isSuperAdmin($callerId) || Authz::isShopMember($callerId, $shopId))) {
            abort(403, 'permission denied');
        }
    }

    /**
     * Mirrors v_batch_expiry_status for one shop: every active batch
     * with an expiry_date on a has_expiry product, with quantity_on_hand
     * from the inventory ledger, stock_value, days_remaining, and the
     * computed status.
     */
    private function batchStatusRows(string $shopId): array
    {
        $shopSettings = ShopSetting::where('shop_id', $shopId)->first();
        // Pure calendar-date "today" in Asia/Dhaka, re-parsed with no
        // timezone attached so it diffs cleanly against expiry_date
        // (a DATE column, likewise parsed with no timezone) - avoids a
        // fractional-day offset from comparing two different timezones'
        // midnights.
        $today = Carbon::parse(Carbon::now('Asia/Dhaka')->toDateString())->startOfDay();

        $batches = InventoryBatch::where('shop_id', $shopId)
            ->whereNotNull('expiry_date')
            ->where('status', 'active')
            ->get();

        $rows = [];
        foreach ($batches as $b) {
            $product = Product::find($b->product_id);
            if (! $product || ! $product->has_expiry) {
                continue;
            }

            $qtyOnHand = (float) (DB::table('inventory_ledger')
                ->where('batch_id', $b->id)
                ->selectRaw('COALESCE(SUM(quantity_in - quantity_out), 0) as net')
                ->value('net') ?? 0);

            $expiryDate = Carbon::parse($b->expiry_date)->startOfDay();
            $daysRemaining = $today->diffInDays($expiryDate, false);

            $alertDays = max(
                (int) ($product->expiry_alert_days ?? 30),
                (int) ($shopSettings->default_expiry_alert_days ?? 30)
            );
            $returnWindowDays = (int) ($product->supplier_return_window_days
                ?? $shopSettings->default_supplier_return_window_days
                ?? 7);

            if ($daysRemaining < 0) {
                $status = 'expired';
            } elseif ($daysRemaining <= $returnWindowDays) {
                $status = 'return_now';
            } elseif ($daysRemaining <= $alertDays) {
                $status = 'nearing_expiry';
            } else {
                $status = 'fresh';
            }

            $rows[] = [
                'batch_id' => $b->id,
                'shop_id' => $b->shop_id,
                'product_id' => $b->product_id,
                'product' => $product,
                'batch_number' => $b->batch_number,
                'manufacturing_date' => $b->manufacturing_date,
                'expiry_date' => $b->expiry_date,
                'unit_cost' => (float) $b->unit_cost,
                'quantity_received' => $b->quantity_received,
                'quantity_on_hand' => $qtyOnHand,
                'stock_value' => round($qtyOnHand * (float) $b->unit_cost, 2),
                'days_remaining' => (int) $daysRemaining,
                'status' => $status,
            ];
        }

        return $rows;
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

        // Resolve each batch's most recent supplier via goods_receipt_items/goods_receipts.
        $supplierByBatch = [];
        foreach ($rows as $r) {
            $batchId = $r['batch_id'];
            if (isset($supplierByBatch[$batchId])) {
                continue;
            }
            $gri = GoodsReceiptItem::where('batch_id', $batchId)
                ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.grn_id')
                ->where('goods_receipts.shop_id', $shopId)
                ->orderByDesc('goods_receipts.receive_date')
                ->orderByDesc('goods_receipts.created_at')
                ->first(['goods_receipts.supplier_id']);
            $supplierByBatch[$batchId] = $gri?->supplier_id;
        }

        $out = [];
        foreach ($rows as $r) {
            $batchSupplierId = $supplierByBatch[$r['batch_id']] ?? null;

            if ($status) {
                if ($status === 'at_risk') {
                    if (! in_array($r['status'], ['nearing_expiry', 'return_now', 'expired'], true)) {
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
                'product_name' => $r['product']->name,
                'product_code' => $r['product']->product_code,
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
