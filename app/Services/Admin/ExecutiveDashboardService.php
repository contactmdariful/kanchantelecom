<?php

namespace App\Services\Admin;

use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Faithful port of get_executive_dashboard(p_range, p_start, p_end).
 *
 * Gated to super_admin only (abort(403, 'forbidden') otherwise, matching
 * the original's `RAISE EXCEPTION 'forbidden' USING ERRCODE = '42501'`).
 * Because the gate requires super_admin, and ShopScope already bypasses
 * itself for super_admins, this is genuinely org-wide by design on both
 * sides - no withoutShopScope() workaround is needed here (unlike the
 * three RPCs fixed earlier this session), since the only caller who can
 * ever reach this code is already exempt from that scope. Built on raw
 * DB::table() query-builder calls throughout regardless, to mirror the
 * original SQL as literally as possible and avoid any Eloquent-model
 * global-scope surprises entirely.
 *
 * Range resolution mirrors the original's CASE statement exactly,
 * including its specific fallback (`ELSE` -> same as 'mtd') for an
 * unrecognized p_range value.
 */
class ExecutiveDashboardService
{
    public function run(?string $uid, ?string $range, ?string $start, ?string $end): array
    {
        if (! Authz::isSuperAdmin($uid)) {
            abort(403, 'forbidden');
        }

        $today = Carbon::parse(BdDate::today());
        [$vStart, $vEnd] = $this->resolveRange($range, $start, $end, $today);

        $todaySales = (float) DB::table('sales')
            ->where('status', 'confirmed')->where('date', $today->toDateString())
            ->sum('total_amount');

        $totals = $this->buildTotals($today, $vStart, $vEnd, $todaySales);
        [$topShops, $lowestShops] = $this->buildShopBreakdown($vStart, $vEnd);
        $topProducts = $this->buildTopProducts($vStart, $vEnd);
        $topCustomers = $this->buildTopCustomers($vStart, $vEnd);
        $topStaff = $this->buildTopStaff($vStart, $vEnd);
        $activity = $this->buildActivity();
        $notifications = $this->buildNotifications($today);

        return [
            'range' => ['key' => $range ?? 'mtd', 'start' => $vStart->toDateString(), 'end' => $vEnd->toDateString()],
            'totals' => $totals,
            'top_shops' => $topShops,
            'lowest_shops' => $lowestShops,
            'top_products' => $topProducts,
            'top_customers' => $topCustomers,
            'top_staff' => $topStaff,
            'activity' => $activity,
            'notifications' => $notifications,
            'generated_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function resolveRange(?string $range, ?string $start, ?string $end, Carbon $today): array
    {
        return match (strtolower($range ?? 'mtd')) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'last_7' => [$today->copy()->subDays(6), $today->copy()],
            'last_30' => [$today->copy()->subDays(29), $today->copy()],
            'mtd' => [$today->copy()->startOfMonth(), $today->copy()],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->startOfMonth()->subDay(),
            ],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()],
            'custom' => [
                $start !== null ? Carbon::parse($start) : $today->copy(),
                $end !== null ? Carbon::parse($end) : $today->copy(),
            ],
            default => [$today->copy()->startOfMonth(), $today->copy()],
        };
    }

    private function buildTotals(Carbon $today, Carbon $vStart, Carbon $vEnd, float $todaySales): array
    {
        $totalShops = (int) DB::table('shops')->count();
        $activeShops = (int) DB::table('shops')->where('status', 'active')->count();

        $rangeSales = (float) DB::table('sales')
            ->where('status', 'confirmed')
            ->whereBetween('date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->sum('total_amount');

        $rangePurchases = (float) DB::table('purchases')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereBetween('date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->sum('total_amount');

        $grossProfit = $this->sumGrossProfit($vStart, $vEnd);

        $rangeExpenses = (float) DB::table('expenses')
            ->whereBetween('date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->sum('amount');

        $netProfit = $grossProfit - $rangeExpenses;

        $cashBalance = (float) DB::table('accounts')
            ->where('status', 'active')->where('account_type', 'cash')->sum('current_balance');

        $bankBalance = (float) DB::table('accounts')
            ->where('status', 'active')->whereIn('account_type', ['bank', 'mobile_banking'])->sum('current_balance');

        $receivables = (float) DB::table('dues')->where('status', 'pending')->sum('remaining_amount');

        $payables = (float) DB::table('purchases')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->where('due_amount', '>', 0)
            ->sum('due_amount');

        $inventoryValue = (float) DB::table('stock_items')->where('status', 'in_stock')->sum('cost_price');

        $lowStockCount = (int) DB::table('products as p')
            ->where('p.status', 'active')->where('p.track_type', 'quantity')
            ->where('p.low_stock_limit', '>', 0)
            ->whereRaw('(SELECT COUNT(*) FROM stock_items si WHERE si.product_id = p.id AND si.status = ?) <= p.low_stock_limit', ['in_stock'])
            ->count();

        $outOfStockCount = (int) DB::table('products as p')
            ->where('p.status', 'active')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('stock_items as si')
                    ->whereColumn('si.product_id', 'p.id')->where('si.status', 'in_stock');
            })
            ->count();

        return [
            'total_shops' => $totalShops,
            'active_shops' => $activeShops,
            'today_sales' => $todaySales,
            'range_sales' => $rangeSales,
            'gross_profit' => $grossProfit,
            'range_expenses' => $rangeExpenses,
            'net_profit' => $netProfit,
            'cash_balance' => $cashBalance,
            'bank_balance' => $bankBalance,
            'receivables' => $receivables,
            'payables' => $payables,
            'inventory_value' => $inventoryValue,
            'low_stock_count' => $lowStockCount,
            'out_of_stock_count' => $outOfStockCount,
        ];
    }

    /**
     * Per-line gross profit: (unit_price - COALESCE(stock_item.cost_price,
     * product.purchase_price, 0)) * quantity, for confirmed sales in range.
     * Deliberately uses the stock_item/product cost fallback chain exactly
     * as the original does, rather than sale_items.unit_cost (which exists
     * in the schema but is NOT what the original RPC reads).
     */
    private function sumGrossProfit(Carbon $vStart, Carbon $vEnd): float
    {
        $rows = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('stock_items as sti', 'sti.id', '=', 'si.stock_item_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.status', 'confirmed')
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('si.unit_price, si.quantity, sti.cost_price, p.purchase_price')
            ->get();

        return (float) $rows->sum(function ($r) {
            $cost = $r->cost_price ?? $r->purchase_price ?? 0;

            return ((float) $r->unit_price - (float) $cost) * (float) $r->quantity;
        });
    }

    /** @return array{0: array, 1: array} */
    private function buildShopBreakdown(Carbon $vStart, Carbon $vEnd): array
    {
        $shopItemRows = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('stock_items as sti', 'sti.id', '=', 'si.stock_item_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.status', 'confirmed')
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('s.shop_id, si.unit_price, si.quantity, sti.cost_price, p.purchase_price')
            ->get()
            ->groupBy('shop_id');

        $salesByShop = DB::table('sales')
            ->where('status', 'confirmed')
            ->whereBetween('date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('shop_id, SUM(total_amount) as sales')
            ->groupBy('shop_id')
            ->pluck('sales', 'shop_id');

        $shops = DB::table('shops')->where('status', 'active')->select('id', 'name')->get();

        $shopSales = $shops->map(function ($sh) use ($salesByShop, $shopItemRows) {
            $items = $shopItemRows->get($sh->id, collect());
            $profit = (float) $items->sum(function ($r) {
                $cost = $r->cost_price ?? $r->purchase_price ?? 0;

                return ((float) $r->unit_price - (float) $cost) * (float) $r->quantity;
            });

            return [
                'shop_id' => $sh->id,
                'name' => $sh->name,
                'sales' => (float) ($salesByShop[$sh->id] ?? 0),
                'profit' => $profit,
            ];
        });

        $topShops = $shopSales->sortByDesc('sales')->take(5)->values()->all();
        $lowestShops = $shopSales->sortBy('sales')->take(5)->values()->all();

        return [$topShops, $lowestShops];
    }

    private function buildTopProducts(Carbon $vStart, Carbon $vEnd): array
    {
        return DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->join('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.status', 'confirmed')
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('p.id as product_id, p.name, SUM(si.quantity) as qty, SUM(si.unit_price * si.quantity) as revenue')
            ->groupBy('p.id', 'p.name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'product_id' => $r->product_id,
                'name' => $r->name,
                'qty' => (int) $r->qty,
                'revenue' => (float) $r->revenue,
            ])->all();
    }

    private function buildTopCustomers(Carbon $vStart, Carbon $vEnd): array
    {
        return DB::table('sales as s')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'confirmed')
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('c.id as customer_id, c.name, COUNT(s.id) as orders, SUM(s.total_amount) as spent')
            ->groupBy('c.id', 'c.name')
            ->orderByDesc('spent')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'customer_id' => $r->customer_id,
                'name' => $r->name,
                'orders' => (int) $r->orders,
                'spent' => (float) $r->spent,
            ])->all();
    }

    private function buildTopStaff(Carbon $vStart, Carbon $vEnd): array
    {
        return DB::table('sales as s')
            ->leftJoin('profiles as pr', 'pr.user_id', '=', 's.created_by')
            ->where('s.status', 'confirmed')
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->whereNotNull('s.created_by')
            ->selectRaw("s.created_by as user_id, COALESCE(pr.full_name, pr.email, 'Unknown') as name, COUNT(s.id) as orders, SUM(s.total_amount) as sales")
            ->groupBy('s.created_by', 'pr.full_name', 'pr.email')
            ->orderByDesc('sales')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'user_id' => $r->user_id,
                'name' => $r->name,
                'orders' => (int) $r->orders,
                'sales' => (float) $r->sales,
            ])->all();
    }

    private function buildActivity(): array
    {
        return DB::table('audit_logs as a')
            ->leftJoin('profiles as pr', 'pr.user_id', '=', 'a.user_id')
            ->orderByDesc('a.created_at')
            ->limit(20)
            ->selectRaw('a.id, a.entity_type, a.action, a.created_at, a.shop_id, COALESCE(pr.full_name, pr.email) as user_name')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'entity_type' => $r->entity_type,
                'action' => $r->action,
                'created_at' => $r->created_at,
                'shop_id' => $r->shop_id,
                'user_name' => $r->user_name,
            ])->all();
    }

    private function buildNotifications(Carbon $today): array
    {
        $todayStr = $today->toDateString();

        $smsSentToday = (int) DB::table('sms_logs')
            ->whereRaw('DATE(created_at) = ?', [$todayStr])->where('status', 'sent')->count();
        $smsFailedToday = (int) DB::table('sms_logs')
            ->whereRaw('DATE(created_at) = ?', [$todayStr])->where('status', 'failed')->count();
        $pendingDues = (int) DB::table('dues')->where('status', 'pending')->count();

        return [
            'sms_sent_today' => $smsSentToday,
            'sms_failed_today' => $smsFailedToday,
            'pending_dues' => $pendingDues,
        ];
    }
}
