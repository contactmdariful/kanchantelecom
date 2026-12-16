<?php

namespace App\Services\Reports;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Backs ProfitSummaryReport.tsx. The React page itself only needs two raw
 * data sources -- it fetches confirmed/partially-returned `sales` rows
 * directly (for the revenue/paid/due side) and calls the
 * get_sale_items_with_cogs(shop, date_from, date_to) RPC (for the
 * COGS/profit side) -- then runs all the bucketing and profit-margin math
 * client-side in src/lib/profitAggregation.ts. Laravel therefore replicates
 * only these two raw endpoints; the aggregation logic itself does not need
 * to move server-side and stays in the frontend for Phase 6.
 */
class ProfitSummaryReportService
{
    private const REVENUE_SALE_STATUSES = ['confirmed', 'partially_returned'];

    /** Raw sales rows for the report date range (mirrors the direct supabase.from("sales") fetch). */
    public function sales(?string $uid, string $dateFrom, string $dateTo): array
    {
        $shopId = $this->shop($uid);

        return Sale::where('shop_id', $shopId)
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'date', 'invoice_no', 'sale_type', 'customer_id', 'total_amount', 'paid_amount', 'due_amount'])
            ->toArray();
    }

    /**
     * Port of get_sale_items_with_cogs(shop, date_from, date_to): sale-item
     * rows joined to their parent sale's date/status, restricted to the
     * same revenue-counting statuses, carrying each item's already-computed
     * cost_status/unit_cost/total_cost/profit_amount columns (these are
     * populated at sale-completion time by CompletePosSaleService, not
     * recomputed here -- the original RPC is a read-only join, not a
     * recalculation, and this port preserves that).
     */
    public function saleItemsWithCogs(?string $uid, string $dateFrom, string $dateTo): array
    {
        $shopId = $this->shop($uid);

        return SaleItem::where('sale_items.shop_id', $shopId)
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.status', self::REVENUE_SALE_STATUSES)
            ->whereBetween('sales.date', [$dateFrom, $dateTo])
            ->orderBy('sales.date')->orderBy('sale_items.id')
            ->get([
                'sale_items.id', 'sale_items.sale_id', 'sale_items.product_id', 'sale_items.product_name',
                'sale_items.quantity', 'sale_items.unit_price', 'sale_items.unit_cost', 'sale_items.total_cost',
                'sale_items.gross_amount', 'sale_items.discount_amount', 'sale_items.net_amount',
                'sale_items.profit_amount', 'sale_items.cost_status', 'sale_items.is_extra_line',
                'sales.date as sale_date', 'sales.sale_type',
            ])
            ->toArray();
    }

    private function shop(?string $uid): string
    {
        $shopId = Authz::currentShopId($uid);
        if ($shopId === null) {
            throw new AuthorizationException('No active shop context. Please select a shop first.');
        }

        return $shopId;
    }
}
