<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;

/** Units each shop gained or gave away through transfers, for stock checks. */
class StockTransferCounts
{
    /** @return array<string, int> "shopId|productId" => received in minus sent out */
    public static function net(?string $shopId = null): array
    {
        $net = [];
        $rows = fn () => DB::table('stock_transfer_items as i')->join('stock_transfers as t', 't.id', '=', 'i.transfer_id');

        foreach ([
            [-1, 't.from_shop_id', 'i.from_product_id', ['sent', 'received']],
            [1, 't.to_shop_id', 'i.to_product_id', ['received']],
        ] as [$sign, $shop, $product, $statuses]) {
            $counted = $rows()->whereIn('t.status', $statuses)
                ->when($shopId !== null, fn ($q) => $q->where($shop, $shopId))
                ->groupBy($shop, $product)
                ->get([DB::raw("{$shop} as shop_id"), DB::raw("{$product} as product_id"), DB::raw('COUNT(*) as qty')]);
            foreach ($counted as $r) {
                $key = $r->shop_id.'|'.$r->product_id;
                $net[$key] = ($net[$key] ?? 0) + $sign * (int) $r->qty;
            }
        }

        return $net;
    }
}
