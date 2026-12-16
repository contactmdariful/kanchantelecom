<?php

namespace App\Services\Purchasing;

use App\Models\InventoryLedger;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockItem;
use App\Services\Authz;

/**
 * Faithful port of the Postgres `get_purchase_edit_lock_info(_purchase_id)`
 * RPC: lists every stock item from a purchase that has already left
 * `in_stock` status (sold, returned, etc.) - the UI uses this to warn
 * before editing a purchase that some of its items are no longer
 * freely editable, and to show which invoice they went out on.
 */
class PurchaseEditLockInfoService
{
    public function run(?string $callerId, string $purchaseId): array
    {
        if (! $callerId) {
            abort(403, 'Not authenticated');
        }

        $purchase = Purchase::find($purchaseId);
        if (! $purchase) {
            abort(404, 'Purchase not found');
        }

        $shopId = $purchase->shop_id;
        if (! Authz::isSuperAdmin($callerId) && ! Authz::isShopMember($callerId, $shopId)) {
            abort(403, 'Access denied for this shop');
        }

        $batchOutCount = InventoryLedger::where('reference_type', 'purchase')
            ->where('reference_id', $purchaseId)
            ->where('quantity_out', '>', 0)
            ->count();

        $items = StockItem::where('purchase_id', $purchaseId)
            ->where('status', '!=', 'in_stock')
            ->with('product')
            ->get();

        $rows = [];
        foreach ($items as $si) {
            $product = $si->product; // relies on StockItem::product() belongsTo, same join as the SQL
            $productName = $product?->name ?? '';
            $model = trim((string) ($product?->model ?? ''));
            if ($model !== '') {
                $productName .= " ({$model})";
            }

            $unitLabel = $si->imei1 ?: ($si->serial_number ?: 'Quantity unit');

            $sale = $si->sale_id ? Sale::find($si->sale_id) : null;
            $invoiceNo = $sale?->business_invoice_no ?? $sale?->invoice_no;
            if (! $invoiceNo) {
                $fallbackSale = Sale::join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
                    ->where('sale_items.product_id', $si->product_id)
                    ->where('sales.shop_id', $shopId)
                    ->where('sales.status', 'confirmed')
                    ->where('sales.created_at', '>=', $purchase->created_at)
                    ->orderByDesc('sales.created_at')
                    ->limit(1)
                    ->first(['sales.business_invoice_no', 'sales.invoice_no']);
                $invoiceNo = $fallbackSale?->business_invoice_no ?? $fallbackSale?->invoice_no;
            }

            $rows[] = [
                'stock_item_id' => $si->id,
                'product_id' => $si->product_id,
                'product_name' => $productName,
                'unit_label' => $unitLabel,
                'status' => $si->status,
                'invoice_no' => $invoiceNo,
                'invoice_certain' => $si->sale_id !== null,
                'batch_out_count' => $batchOutCount,
            ];
        }

        usort($rows, fn ($a, $b) => strcmp((string) $a['product_name'], (string) $b['product_name']));

        return array_values($rows);
    }
}
