<?php

namespace App\Services\Service;

use Illuminate\Support\Facades\DB;

/**
 * Units fitted to (or held for) service jobs have left stock without a sale
 * line of their own, so the stock reconciliation has to know about them.
 */
class ServicePartCounts
{
    /** @return array<string,int> "shop|product" => units used */
    public static function used(?string $shopId = null): array
    {
        return DB::table('service_job_parts as p')
            ->leftJoin('stock_items as u', 'u.id', '=', 'p.stock_item_id')
            ->whereNull('p.removed_at')
            ->where(fn ($q) => $q->whereNull('u.id')->orWhereIn('u.status', ['reserved', 'sold']))
            ->when($shopId !== null, fn ($q) => $q->where('p.shop_id', $shopId))
            ->groupBy('p.shop_id', 'p.product_id')
            ->get([DB::raw('p.shop_id as shop_id'), DB::raw('p.product_id as product_id'), DB::raw('count(*) as qty')])
            ->mapWithKeys(fn ($r) => [$r->shop_id.'|'.$r->product_id => (int) $r->qty])
            ->all();
    }
}
