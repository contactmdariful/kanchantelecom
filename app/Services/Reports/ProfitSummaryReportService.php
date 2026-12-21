<?php

namespace App\Services\Reports;

use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Authz;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Backs ProfitSummaryReport.tsx. The React page itself only needs two raw
 * data sources -- it fetches confirmed/partially-returned `sales` rows
 * directly (for the revenue/paid/due side) and calls the
 * get_sale_items_with_cogs(_shop_id, _from_date, _to_date) RPC (for the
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
     * Faithful port of get_sale_items_with_cogs(_shop_id uuid, _from_date
     * date, _to_date date). Fetched from the live Postgres source directly
     * (pg_get_functiondef) -- an earlier Laravel port of this method was a
     * much simpler plain join that silently dropped the function's entire
     * sales-return-reversal computation; this replaces that with a faithful
     * reproduction, found and fixed via frontend smoke testing (the page's
     * own comment above its call site says this dataset is "already net of
     * completed return/exchange reversals... No second adjustment may be
     * applied on top of these rows" -- so the frontend genuinely depends on
     * these reversal-adjusted columns coming back correctly).
     *
     * Two things reproduced exactly, not "fixed":
     * - The original takes an explicit `_shop_id` parameter and filters
     *   `s.shop_id = _shop_id` directly -- it does NOT derive shop_id from
     *   the caller's current active shop (`current_shop_id()`), and its
     *   body contains no authorization/membership check at all (it's
     *   SECURITY DEFINER with no guard). This means, in the original, any
     *   authenticated caller can read any shop's profit figures by passing
     *   a different shop_id. This is an existing permissiveness in the
     *   live system, not something introduced by this port -- preserved
     *   as-is per this project's "preserve behavior exactly" rule.
     * - The reversal CTE only ever considers `returns` rows with
     *   status = 'completed' AND is_deleted = false, aggregated per
     *   sale_item_id; a sale_item with no matching return row gets zeroed
     *   (COALESCE) reversal columns, not nulls.
     */
    public function saleItemsWithCogs(?string $uid, string $shopId, string $dateFrom, string $dateTo): array
    {
        $rev = ReturnItem::query()
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->where('returns.shop_id', $shopId)
            ->where('returns.status', 'completed')
            ->where(DB::raw('COALESCE(returns.is_deleted, false)'), false)
            ->whereNotNull('return_items.sale_item_id')
            ->groupBy('return_items.sale_item_id')
            ->selectRaw('return_items.sale_item_id as sale_item_id')
            ->selectRaw('SUM(COALESCE(return_items.quantity, 0)) as ret_qty')
            ->selectRaw('SUM(COALESCE(return_items.revenue_reversal, 0)) as rev_rev')
            ->selectRaw('SUM(COALESCE(return_items.cogs_reversal, 0)) as cogs_rev');

        // Columns pulled straight from sale_items (quantity, unit_price,
        // discount, total, extra_line_cost, gross_amount, discount_amount,
        // profit_amount) go through SaleItem's own Eloquent casts, so they
        // already serialize as real JSON numbers. The DB::raw(...) aliased
        // columns below are computed/joined expressions with no model
        // attribute behind them - casts never apply to those, so without
        // the explicit (float)/(int) casts in the ->map() below they would
        // reach the frontend as PHP/PDO strings, the same bug class as the
        // Personal Ledger "Total Deposit" concatenation bug (JS does
        // `total += row.calc_total` style math on this exact dataset, per
        // profitAggregation.ts).
        $rows = SaleItem::withoutShopScope()
            ->joinSub($rev, 'rev', 'rev.sale_item_id', '=', 'sale_items.id', 'left')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.shop_id', $shopId)
            ->whereDate('sales.date', '>=', $dateFrom)
            ->whereDate('sales.date', '<=', $dateTo)
            ->whereIn('sales.status', ['confirmed', 'returned', 'partially_returned'])
            ->orderBy('sales.date')->orderBy('sale_items.id')
            ->get([
                'sale_items.id', 'sale_items.sale_id', 'sale_items.product_id',
                'sale_items.quantity', 'sale_items.unit_price', 'sale_items.discount',
                'sale_items.total', 'sale_items.is_extra_line', 'sale_items.extra_line_kind',
                'sale_items.extra_line_cost', 'sale_items.extra_line_label',
                DB::raw('COALESCE(products.name, sale_items.extra_line_label) as product_name'),
                DB::raw('products.item_code as product_code'),
                DB::raw('products.model as product_model'),
                DB::raw('sale_items.unit_cost as cogs'),
                DB::raw('(COALESCE(sale_items.net_amount, 0) - COALESCE(rev.rev_rev, 0)) as calc_total'),
                'sale_items.gross_amount', 'sale_items.discount_amount',
                DB::raw('(COALESCE(sale_items.net_amount, 0) - COALESCE(rev.rev_rev, 0)) as net_amount'),
                'sale_items.profit_amount', 'sale_items.cost_status',
                DB::raw('COALESCE(rev.ret_qty, 0) as returned_quantity'),
                DB::raw('COALESCE(rev.rev_rev, 0) as revenue_reversal'),
                DB::raw('COALESCE(rev.cogs_rev, 0) as cogs_reversal'),
                DB::raw('(COALESCE(sale_items.unit_cost, 0) * sale_items.quantity - COALESCE(rev.cogs_rev, 0)) as net_cogs'),
            ]);

        return $rows->map(function (SaleItem $row) {
            $arr = $row->toArray();
            foreach (['cogs', 'calc_total', 'net_amount', 'returned_quantity', 'revenue_reversal', 'cogs_reversal', 'net_cogs'] as $field) {
                if (array_key_exists($field, $arr) && $arr[$field] !== null) {
                    $arr[$field] = (float) $arr[$field];
                }
            }
            if (array_key_exists('product_code', $arr) && $arr['product_code'] !== null) {
                $arr['product_code'] = (int) $arr['product_code'];
            }

            return $arr;
        })->all();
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
