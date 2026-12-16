<?php

namespace App\Services\Reports;

use App\Services\BdDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of get_monthly_profit_trend(_shop_id, _start_date).
 * Note: the original Postgres function has no authorization check at
 * all in its body - ported with none either, faithful to the
 * original rather than adding a check that wasn't there.
 */
class MonthlyProfitTrendService
{
    public function run(string $shopId, string $startDate): array
    {
        $start = Carbon::parse($startDate)->startOfMonth();
        $end = Carbon::parse(BdDate::today())->startOfMonth();

        $months = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $months[] = $cursor->format('Y-m');
            $cursor->addMonthNoOverflow();
        }

        // monthly_sales: sum(total_amount) grouped by to_char(date,'YYYY-MM')
        $monthlySales = DB::table('sales')
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month_key, SUM(total_amount) as rev")
            ->where('shop_id', $shopId)
            ->where('date', '>=', $startDate)
            ->where('status', '!=', 'cancelled')
            ->groupBy('month_key')
            ->pluck('rev', 'month_key');

        // rev CTE: per sale_item_id, sum of cogs_reversal from completed, non-deleted returns
        $revBySaleItem = DB::table('return_items')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->where('returns.shop_id', $shopId)
            ->where('returns.status', 'completed')
            ->where(function ($q) {
                $q->where('returns.is_deleted', false)->orWhereNull('returns.is_deleted');
            })
            ->whereNotNull('return_items.sale_item_id')
            ->selectRaw('return_items.sale_item_id, SUM(COALESCE(return_items.cogs_reversal, 0)) as cogs_rev')
            ->groupBy('return_items.sale_item_id')
            ->pluck('cogs_rev', 'sale_item_id');

        // monthly_cogs: sum(unit_cost*quantity - cogs_rev) grouped by month, for
        // sales with status in (confirmed, returned, partially_returned)
        $cogsRows = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->where('sales.shop_id', $shopId)
            ->where('sales.date', '>=', $startDate)
            ->whereIn('sales.status', ['confirmed', 'returned', 'partially_returned'])
            ->selectRaw("DATE_FORMAT(sales.date, '%Y-%m') as month_key, sale_items.id as sale_item_id, COALESCE(sale_items.unit_cost,0) * sale_items.quantity as line_cost")
            ->get();

        $monthlyCogs = [];
        foreach ($cogsRows as $row) {
            $cogsRev = (float) ($revBySaleItem[$row->sale_item_id] ?? 0);
            $monthlyCogs[$row->month_key] = ($monthlyCogs[$row->month_key] ?? 0) + ((float) $row->line_cost - $cogsRev);
        }

        // monthly_expenses
        $monthlyExpenses = DB::table('expenses')
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month_key, SUM(amount) as exp")
            ->where('shop_id', $shopId)
            ->where('date', '>=', $startDate)
            ->groupBy('month_key')
            ->pluck('exp', 'month_key');

        $out = [];
        foreach ($months as $monthLabel) {
            $out[] = [
                'month_label' => $monthLabel,
                'revenue' => round((float) ($monthlySales[$monthLabel] ?? 0), 2),
                'cogs' => round((float) ($monthlyCogs[$monthLabel] ?? 0), 2),
                'expenses' => round((float) ($monthlyExpenses[$monthLabel] ?? 0), 2),
            ];
        }

        return $out;
    }
}
