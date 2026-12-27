<?php

namespace App\Services\Admin;

use App\Models\BatchExpiryStatusView;
use App\Services\Activity\ActivityQueryService;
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
    /** A part-returned sale still counts; returns already reduce its total. */
    private const REVENUE_SALE_STATUSES = ['confirmed', 'partially_returned'];

    public function run(?string $uid, ?string $range, ?string $start, ?string $end): array
    {
        if (! Authz::isSuperAdmin($uid)) {
            abort(403, 'forbidden');
        }

        $today = Carbon::parse(BdDate::today());
        [$vStart, $vEnd] = $this->resolveRange($range, $start, $end, $today);

        $todaySales = (float) DB::table('sales')
            ->whereIn('status', self::REVENUE_SALE_STATUSES)->where('date', $today->toDateString())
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
            'shops' => $shops = $this->buildShops($today, $vStart, $vEnd),
            'alerts' => $this->buildAlerts($today, $shops),
            'team_today' => $this->buildTeamToday($today),
            'recent_activity' => app(ActivityQueryService::class)->list($uid, ['shop_id' => null, 'limit' => 10])['rows'],
            'generated_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /** Each shop's own figures, so they can be compared side by side. */
    private function buildShops(Carbon $today, Carbon $vStart, Carbon $vEnd): array
    {
        $range = [$vStart->toDateString(), $vEnd->toDateString()];
        $sales = fn (array $between) => DB::table('sales')
            ->whereIn('status', self::REVENUE_SALE_STATUSES)->whereBetween('date', $between)
            ->groupBy('shop_id')->selectRaw('shop_id, COUNT(*) as n, SUM(total_amount) as total')->get()->keyBy('shop_id');
        $sum = fn ($query, string $column) => $query->groupBy('shop_id')
            ->selectRaw("shop_id, SUM($column) as total")->pluck('total', 'shop_id');

        $todaySales = $sales([$today->toDateString(), $today->toDateString()]);
        $rangeSales = $sales($range);
        $lines = $this->soldLines($vStart, $vEnd)->groupBy('shop_id');
        $expenses = $sum(DB::table('expenses')->whereBetween('date', $range), 'amount');
        $money = $sum(DB::table('accounts')->where('status', 'active')->whereIn('account_type', ['cash', 'bank', 'mobile_banking']), 'current_balance');
        $receivables = $this->openDues()->groupBy('d.shop_id')
            ->selectRaw('d.shop_id as shop_id, SUM(d.remaining_amount) as total')->pluck('total', 'shop_id');
        $payables = $sum(DB::table('purchases')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))->where('due_amount', '>', 0), 'due_amount');
        $stock = $sum(DB::table('stock_items')->where('status', 'in_stock'), 'cost_price');

        return DB::table('shops')->whereIn('status', ['active', 'suspended'])->orderBy('created_at')->orderBy('name')
            ->get(['id', 'name', 'status'])
            ->map(function ($shop) use ($todaySales, $rangeSales, $lines, $expenses, $money, $receivables, $payables, $stock) {
                $id = $shop->id;
                $profit = (float) $lines->get($id, collect())->sum(fn ($r) => $r->revenue - $r->cost);

                return [
                    'shop_id' => $id,
                    'name' => $shop->name,
                    'status' => $shop->status,
                    'today_sales' => (float) ($todaySales[$id]->total ?? 0),
                    'today_count' => (int) ($todaySales[$id]->n ?? 0),
                    'sales' => (float) ($rangeSales[$id]->total ?? 0),
                    'net_profit' => round($profit - (float) ($expenses[$id] ?? 0), 2),
                    'money' => (float) ($money[$id] ?? 0),
                    'receivables' => (float) ($receivables[$id] ?? 0),
                    'payables' => (float) ($payables[$id] ?? 0),
                    'stock_value' => (float) ($stock[$id] ?? 0),
                ];
            })->all();
    }

    /** What the owner should look at, per shop. Only non-zero counts are listed. */
    private function buildAlerts(Carbon $today, array $shops): array
    {
        $names = collect($shops)->pluck('name', 'shop_id');
        $alerts = [];
        $add = function (string $type, $counts) use (&$alerts, $names) {
            foreach ($counts as $shopId => $count) {
                if ($count > 0 && isset($names[$shopId])) {
                    $alerts[] = ['type' => $type, 'shop_id' => $shopId, 'shop_name' => $names[$shopId], 'count' => (int) $count];
                }
            }
        };

        $lots = BatchExpiryStatusView::query()->where('quantity_on_hand', '>', 0)
            ->whereIn('status', ['expired', 'nearing_expiry'])->toBase()->get(['shop_id', 'status']);
        $add('expired', $lots->where('status', 'expired')->countBy('shop_id'));
        $add('expiring', $lots->where('status', 'nearing_expiry')->countBy('shop_id'));
        $add('transfer_waiting', DB::table('stock_transfers')->where('status', 'sent')
            ->groupBy('to_shop_id')->selectRaw('to_shop_id, COUNT(*) as n')->pluck('n', 'to_shop_id'));
        $add('low_stock', DB::table('products as p')
            ->where('p.status', 'active')->where('p.track_type', 'quantity')->where('p.low_stock_limit', '>', 0)
            ->whereRaw('(SELECT COUNT(*) FROM stock_items si WHERE si.product_id = p.id AND si.status = ?) <= p.low_stock_limit', ['in_stock'])
            ->groupBy('p.shop_id')->selectRaw('p.shop_id, COUNT(*) as n')->pluck('n', 'shop_id'));
        $add('sms_failed', DB::table('sms_logs')->whereRaw('DATE(created_at) = ?', [$today->toDateString()])
            ->where('status', 'failed')->groupBy('shop_id')->selectRaw('shop_id, COUNT(*) as n')->pluck('n', 'shop_id'));

        return $alerts;
    }

    /** Who worked today, in which shop, and what they did. */
    private function buildTeamToday(Carbon $today): array
    {
        $day = $today->toDateString();
        $rows = DB::table('activity_logs')->where('created_at', '>=', $day.' 00:00:00')
            ->whereNotNull('user_id')->whereNotNull('shop_id')->where('category', '!=', 'auth')
            ->groupBy('user_id', 'shop_id')
            ->selectRaw('user_id, shop_id, COUNT(*) as actions, MAX(created_at) as last_at')
            ->orderByDesc('last_at')->limit(30)->get();
        $sales = DB::table('sales')->whereIn('status', self::REVENUE_SALE_STATUSES)->where('date', $day)
            ->groupBy('created_by', 'shop_id')->selectRaw('created_by, shop_id, COUNT(*) as n, SUM(total_amount) as total')
            ->get()->keyBy(fn ($r) => $r->created_by.'|'.$r->shop_id);
        $names = app(ActivityQueryService::class)->names($rows->pluck('user_id')->all());
        $shops = DB::table('shops')->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'user_id' => $r->user_id,
            'shop_id' => $r->shop_id,
            'name' => $names[$r->user_id] ?? 'Removed user',
            'shop_name' => $shops[$r->shop_id] ?? '',
            'actions' => (int) $r->actions,
            'sales_count' => (int) ($sales[$r->user_id.'|'.$r->shop_id]->n ?? 0),
            'sales_total' => (float) ($sales[$r->user_id.'|'.$r->shop_id]->total ?? 0),
            'last_at' => Carbon::parse($r->last_at, config('app.timezone'))->toIso8601String(),
        ])->all();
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
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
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

        $receivables = (float) $this->openDues()->sum('d.remaining_amount');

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

    private function openDues()
    {
        return DB::table('dues as d')
            ->leftJoin('sales as s', 's.id', '=', 'd.sale_id')
            ->whereIn('d.status', ['pending', 'partial'])
            ->where(fn ($q) => $q->whereNull('s.id')->orWhereIn('s.status', ['confirmed', 'partially_returned', 'returned']));
    }

    /**
     * Sold lines in the range, net of completed returns, with the same
     * revenue and cost arithmetic as the shop's Profit report, so that the
     * two screens agree.
     */
    private function soldLines(Carbon $vStart, Carbon $vEnd)
    {
        $returned = DB::table('return_items as ri')
            ->join('returns as r', 'r.id', '=', 'ri.return_id')
            ->where('r.status', 'completed')
            ->whereRaw('COALESCE(r.is_deleted, 0) = 0')
            ->whereNotNull('ri.sale_item_id')
            ->groupBy('ri.sale_item_id')
            ->selectRaw('ri.sale_item_id, SUM(COALESCE(ri.quantity, 0)) as qty, SUM(COALESCE(ri.revenue_reversal, 0)) as revenue, SUM(COALESCE(ri.cogs_reversal, 0)) as cogs');

        return DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoinSub($returned, 'rev', 'rev.sale_item_id', '=', 'si.id')
            ->whereIn('s.status', ['confirmed', 'partially_returned', 'returned'])
            ->whereBetween('s.date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('s.shop_id, si.product_id')
            ->selectRaw('si.quantity - COALESCE(rev.qty, 0) as qty')
            ->selectRaw('COALESCE(si.net_amount, 0) - COALESCE(rev.revenue, 0) as revenue')
            ->selectRaw('COALESCE(si.unit_cost, 0) * si.quantity - COALESCE(rev.cogs, 0) as cost')
            ->get();
    }

    private function sumGrossProfit(Carbon $vStart, Carbon $vEnd): float
    {
        return round((float) $this->soldLines($vStart, $vEnd)->sum(fn ($r) => $r->revenue - $r->cost), 2);
    }

    /** @return array{0: array, 1: array} */
    private function buildShopBreakdown(Carbon $vStart, Carbon $vEnd): array
    {
        $shopItemRows = $this->soldLines($vStart, $vEnd)->groupBy('shop_id');

        $salesByShop = DB::table('sales')
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->whereBetween('date', [$vStart->toDateString(), $vEnd->toDateString()])
            ->selectRaw('shop_id, SUM(total_amount) as sales')
            ->groupBy('shop_id')
            ->pluck('sales', 'shop_id');

        $shops = DB::table('shops')->where('status', 'active')->select('id', 'name')->get();

        $shopSales = $shops->map(function ($sh) use ($salesByShop, $shopItemRows) {
            $items = $shopItemRows->get($sh->id, collect());
            $profit = round((float) $items->sum(fn ($r) => $r->revenue - $r->cost), 2);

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
        $lines = $this->soldLines($vStart, $vEnd)->whereNotNull('product_id')->groupBy('product_id');
        $names = DB::table('products')->whereIn('id', $lines->keys())->pluck('name', 'id');

        return $lines->map(fn ($rows, $id) => [
            'product_id' => $id,
            'name' => $names[$id] ?? 'Unknown',
            'qty' => (int) $rows->sum('qty'),
            'revenue' => round((float) $rows->sum('revenue'), 2),
        ])->filter(fn ($p) => $p['qty'] > 0)->sortByDesc('revenue')->take(10)->values()->all();
    }

    private function buildTopCustomers(Carbon $vStart, Carbon $vEnd): array
    {
        return DB::table('sales as s')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->whereIn('s.status', self::REVENUE_SALE_STATUSES)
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
            ->whereIn('s.status', self::REVENUE_SALE_STATUSES)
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
        $pendingDues = (int) $this->openDues()->count();

        return [
            'sms_sent_today' => $smsSentToday,
            'sms_failed_today' => $smsFailedToday,
            'pending_dues' => $pendingDues,
        ];
    }
}
