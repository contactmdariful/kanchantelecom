<?php

namespace App\Services\Sales;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;

/**
 * Faithful port of the Postgres `get_sale_items_for_return(_sale_id)`
 * RPC. Allocates the invoice's total discount across its line items
 * proportionally by line total, then plugs the last item (by
 * `total DESC, id ASC` order) with whatever remainder makes the sum of
 * every item's `calc_total` equal the invoice's net total exactly -
 * avoiding the rounding drift that naive per-line proportional
 * rounding would otherwise leave on the table. This PHP port
 * reproduces that exact ROW_NUMBER/last-item-absorbs-remainder
 * arithmetic rather than recomputing each line independently.
 */
class SaleItemsForReturnService
{
    public function run(string $saleId): array
    {
        $sale = Sale::find($saleId);
        if (! $sale) {
            return [];
        }

        $invoiceSubtotal = (float) $sale->subtotal;
        $invoiceDiscount = (float) $sale->discount_amount;
        $invoiceNet = (float) $sale->total_amount;

        // Same ORDER BY as item_ranks: total DESC, id ASC.
        $items = SaleItem::where('sale_id', $saleId)
            ->orderByDesc('total')
            ->orderBy('id')
            ->get();

        $totalItems = $items->count();
        $sumAllocatedOthers = 0.0;
        $propDiscounts = [];

        // First pass: every item except the last gets a proportional
        // discount, rounded to 2dp exactly like ROUND(...::numeric, 2).
        foreach ($items as $rn => $item) {
            $isLast = ($rn === $totalItems - 1);
            if (! $isLast && $invoiceSubtotal > 0) {
                $propDiscounts[$item->id] = round(((float) $item->total / $invoiceSubtotal) * $invoiceDiscount, 2);
            } else {
                $propDiscounts[$item->id] = 0.0;
            }
            if (! $isLast) {
                $sumAllocatedOthers += (float) $item->total - $propDiscounts[$item->id];
            }
        }

        $rows = [];
        foreach ($items as $rn => $item) {
            $isLast = ($rn === $totalItems - 1);
            $calcTotal = $isLast
                ? $invoiceNet - $sumAllocatedOthers
                : (float) $item->total - $propDiscounts[$item->id];

            $product = $item->product_id ? Product::find($item->product_id) : null;
            $productName = $product?->name ?? $item->extra_line_label;

            $rows[] = [
                'id' => $item->id,
                'sale_id' => $item->sale_id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'total' => $item->total,
                'calc_total' => round($calcTotal, 2),
                'product_name' => $productName,
            ];
        }

        return $rows;
    }
}
