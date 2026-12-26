<?php

namespace App\Services\Sales;

use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\StockItem;

/**
 * Lines of an invoice with the amount actually paid for each (discount shared
 * proportionally) and how much of it is still returnable.
 */
class SaleItemsForReturnService
{
    public function run(string $saleId): array
    {
        $sale = Sale::find($saleId);
        if (! $sale) {
            return [];
        }

        $items = SaleItem::where('sale_id', $saleId)
            ->orderByDesc('total')
            ->orderBy('id')
            ->get();

        // Every return lowers the invoice total, so rebuild the amount the
        // customer originally agreed to pay before sharing it between lines.
        $liveReturns = SalesReturn::where('sale_id', $saleId)
            ->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', false));
        $originalNet = (float) $sale->total_amount + (float) (clone $liveReturns)->sum('total_return_value');
        $lineSum = (float) $items->sum('total');

        $returned = ReturnItem::whereIn('return_id', (clone $liveReturns)->pluck('id'))
            ->get()->groupBy('sale_item_id');

        $rows = [];
        $allocated = 0.0;
        foreach ($items as $rn => $item) {
            // Each line carries its share of the net invoice; the last one
            // absorbs the rounding so the lines add up exactly.
            $calcTotal = $rn === $items->count() - 1
                ? round($originalNet - $allocated, 2)
                : round($lineSum > 0 ? $originalNet * (float) $item->total / $lineSum : 0, 2);
            $allocated += $calcTotal;

            $mine = $returned->get($item->id);
            $returnedQty = (float) ($mine?->sum('quantity') ?? 0);
            $remainingQty = max((float) $item->quantity - $returnedQty, 0);
            $remainingValue = $remainingQty > 0
                ? round(max($calcTotal - (float) ($mine?->sum('return_price') ?? 0), 0), 2)
                : 0.0;

            $product = $item->product_id ? Product::find($item->product_id) : null;
            $unit = $item->stock_item_id ? StockItem::find($item->stock_item_id) : null;

            $rows[] = [
                'id' => $item->id,
                'sale_id' => $item->sale_id,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'total' => $item->total,
                'calc_total' => $calcTotal,
                'product_name' => $product?->name ?? $item->extra_line_label,
                'stock_item_id' => $item->stock_item_id,
                'imei1' => $unit?->imei1,
                'serial_number' => $unit?->serial_number,
                'barcode' => $unit?->barcode,
                'returned_qty' => $returnedQty,
                'remaining_qty' => $remainingQty,
                'remaining_value' => $remainingValue,
            ];
        }

        return $rows;
    }
}
