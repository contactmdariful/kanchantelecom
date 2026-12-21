<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Due;
use App\Models\Expense;
use App\Models\PersonalLedgerPerson;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use App\Services\Authz;
use App\Services\BdDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Faithful Laravel port of the dashboard-overview data the React frontend's
 * src/hooks/useDashboardOverview.ts pulls directly from Supabase (plain
 * table queries + the get_erp_cash_overview RPC). Kept as five separate
 * methods -- one per original query/RPC -- so each maps 1:1 onto a
 * separate React Query hook/endpoint, exactly like the frontend already
 * splits them (useSalesOverview, useAccountsOverview,
 * useCustomerDueOverview, useAmanatHawlatOverview, useRecentPurchases).
 * This keeps the eventual Phase 6 frontend rewiring mechanical.
 */
class DashboardOverviewService
{
    private const REVENUE_SALE_STATUSES = ['confirmed', 'partially_returned'];

    /**
     * Port of useSalesOverview(): today/week/month buckets + a 7-day series.
     * All date-bucket math is done in PHP against the shop's local (Asia/Dhaka)
     * calendar day, matching the frontend's UTC-anchored arithmetic (both are
     * timezone-safe ways of avoiding the toISOString() local-midnight bug
     * documented in docs/schema-conversion-notes.md).
     */
    public function salesOverview(?string $uid): array
    {
        $shopId = $this->shop($uid);

        $today = BdDate::today();
        $todayCarbon = Carbon::parse($today);
        // BD week starts Sunday, same as startOfWeekBD() in the frontend.
        $weekStart = $todayCarbon->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
        $monthStart = $todayCarbon->copy()->startOfMonth()->toDateString();

        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $days[] = $todayCarbon->copy()->subDays($i)->toDateString();
        }
        $from = min($monthStart, $weekStart, $days[0]);

        $allRows = Sale::where('shop_id', $shopId)
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->where('date', '>=', $from)
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'date', 'sale_type', 'total_amount', 'paid_amount', 'due_amount']);

        $monthRows = $allRows->filter(fn ($r) => $r->date->toDateString() >= $monthStart);

        $bucket = function ($rows) {
            $total = $rows->sum(fn ($r) => (float) $r->total_amount);
            $paid = $rows->sum(fn ($r) => (float) $r->paid_amount);
            $due = $rows->sum(fn ($r) => (float) $r->due_amount);
            $cashCount = $rows->where('sale_type', 'cash')->count();
            $dueCount = $rows->count() - $cashCount;

            return [
                'total' => $total, 'paid' => $paid, 'due' => $due,
                'count' => $rows->count(), 'cashCount' => $cashCount, 'dueCount' => $dueCount,
            ];
        };

        $series = array_map(function ($d) use ($allRows) {
            $dayRows = $allRows->filter(fn ($r) => $r->date->toDateString() === $d);

            return [
                'date' => $d,
                'label' => substr($d, 5),
                'total' => $dayRows->sum(fn ($r) => (float) $r->total_amount),
            ];
        }, $days);

        $weekRows = $allRows->filter(fn ($r) => $r->date->toDateString() >= $weekStart);

        return [
            'today' => $bucket($monthRows->filter(fn ($r) => $r->date->toDateString() === $today)),
            'week' => $bucket($weekRows),
            'month' => $bucket($monthRows),
            'series' => $series,
        ];
    }

    /**
     * Port of useAccountsOverview() / the get_erp_cash_overview() RPC:
     * current balance, today's inflow/outflow, and variance (current_balance
     * vs. opening_balance + lifetime net of active transactions -- a drift
     * detector, not a correction) per active account, grouped into
     * cash/bank/mfs/recharge totals.
     */
    public function accountsOverview(?string $uid): array
    {
        $shopId = $this->shop($uid);
        $today = BdDate::today();

        $accounts = Account::where('shop_id', $shopId)->where('status', 'active')
            ->orderBy('account_type')->orderBy('name')->get();

        $enriched = $accounts->map(function (Account $a) use ($today) {
            $todayIn = (float) $a->transactions()
                ->where('type', 'credit')->where('status', 'active')->where('date', $today)
                ->sum('amount');
            $todayOut = (float) $a->transactions()
                ->where('type', 'debit')->where('status', 'active')->where('date', $today)
                ->sum('amount');

            $lifetimeNet = (float) $a->transactions()->where('status', 'active')->get()
                ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);
            $expectedBalance = (float) ($a->opening_balance ?? 0) + $lifetimeNet;
            $variance = (float) $a->current_balance - $expectedBalance;

            return [
                'id' => $a->id,
                'name' => $a->name,
                'account_type' => $a->account_type,
                'current_balance' => (float) $a->current_balance,
                'todayIn' => $todayIn,
                'todayOut' => $todayOut,
                'variance' => $variance,
            ];
        });

        $sumType = fn ($type) => $enriched->where('account_type', $type)->sum('current_balance');
        $totals = [
            'cash' => $sumType('cash'),
            'bank' => $sumType('bank'),
            'mfs' => $sumType('mobile_banking'),
            'recharge' => $sumType('mobile_recharge'),
        ];
        $grandVariance = $enriched->sum(fn ($a) => abs($a['variance']));

        return [
            'accounts' => $enriched->values(),
            'totals' => $totals,
            'grand' => array_sum($totals),
            'hasVariance' => $grandVariance > 0.01,
        ];
    }

    /**
     * Faithful port of the get_erp_cash_overview() RPC itself - distinct
     * from accountsOverview() above (which is the frontend hook's grouped/
     * totalled shape for a dashboard widget). This RPC returns a flat table
     * of accounts with the exact original column names
     * (account_id/account_name/today_inflow/today_outflow), and - like
     * get_account_period_summary's aggregate branch - faithfully preserves
     * the original's nullable-shop edge case: if the caller has no active
     * shop set, `v_shop IS NULL OR a.shop_id = v_shop` becomes a no-op and
     * every active account across every shop is returned, rather than
     * throwing the stricter "no active shop" error accountsOverview() uses.
     */
    public function erpCashOverview(?string $uid): array
    {
        $shopId = Authz::currentShopId($uid);
        $today = BdDate::today();

        // withoutShopScope() on both Account and its transactions() relation:
        // both models use the BelongsToShop/ShopScope global scope, which
        // for an authenticated non-super-admin caller with no active shop
        // forces `whereRaw('1 = 0')` (default-deny) - the opposite of the
        // original SQL's `v_shop IS NULL OR a.shop_id = v_shop` no-op. Left
        // in place, that scope would silently zero out this RPC for any
        // ordinary caller with no active shop, instead of the original's
        // "every active account across every shop" fallback.
        $accountsQuery = Account::withoutShopScope()->where('status', 'active');
        if ($shopId !== null) {
            $accountsQuery->where('shop_id', $shopId);
        }
        $accounts = $accountsQuery->orderBy('account_type')->orderBy('name')->get();

        return $accounts->map(function (Account $a) use ($today) {
            $todayInflow = (float) $a->transactions()->withoutShopScope()
                ->where('type', 'credit')->where('status', 'active')->where('date', $today)->sum('amount');
            $todayOutflow = (float) $a->transactions()->withoutShopScope()
                ->where('type', 'debit')->where('status', 'active')->where('date', $today)->sum('amount');
            $lifetimeNet = (float) $a->transactions()->withoutShopScope()->where('status', 'active')->get()
                ->sum(fn ($t) => $t->type === 'credit' ? (float) $t->amount : -(float) $t->amount);
            $expectedBalance = (float) ($a->opening_balance ?? 0) + $lifetimeNet;
            $variance = (float) $a->current_balance - $expectedBalance;

            return [
                'account_id' => $a->id,
                'account_name' => $a->name,
                'account_type' => $a->account_type,
                'current_balance' => (float) $a->current_balance,
                'today_inflow' => $todayInflow,
                'today_outflow' => $todayOutflow,
                'variance' => round($variance, 2),
            ];
        })->values()->all();
    }

    /**
     * Port of useCustomerDueOverview(): open dues (pending/partial, on a
     * non-cancelled sale -- cancelled-sale dues are auto-resolved and never
     * counted, see cancel_sale's port) aggregated into an aging bucket
     * (<=30 / <=60 / >60 days since the sale date) plus the top 5 by amount.
     */
    public function customerDueOverview(?string $uid): array
    {
        $shopId = $this->shop($uid);
        $today = BdDate::today();
        $todayTs = Carbon::parse($today)->startOfDay()->timestamp;

        $rows = Due::where('dues.shop_id', $shopId)
            ->whereIn('dues.status', ['pending', 'partial'])
            ->where('dues.remaining_amount', '>', 0)
            ->join('sales', 'sales.id', '=', 'dues.sale_id')
            ->whereIn('sales.status', ['confirmed', 'partially_returned', 'returned'])
            ->leftJoin('customers', 'customers.id', '=', 'dues.customer_id')
            ->orderByDesc('dues.remaining_amount')->orderBy('dues.id')
            ->get([
                'dues.id', 'dues.remaining_amount', 'dues.customer_id',
                'customers.name as customer_name', 'sales.date as sale_date',
            ]);

        $total = 0;
        $aging = ['fresh' => 0, 'mid' => 0, 'old' => 0];
        $enriched = $rows->map(function ($r) use (&$total, &$aging, $todayTs) {
            $days = 0;
            if ($r->sale_date) {
                $days = max(0, intdiv($todayTs - Carbon::parse($r->sale_date)->startOfDay()->timestamp, 86400));
            }
            $amt = (float) $r->remaining_amount;
            $total += $amt;
            if ($days <= 30) {
                $aging['fresh'] += $amt;
            } elseif ($days <= 60) {
                $aging['mid'] += $amt;
            } else {
                $aging['old'] += $amt;
            }

            return [
                'id' => $r->id,
                'customerId' => $r->customer_id,
                'customerName' => $r->customer_name ?: '—',
                'amount' => $amt,
                'days' => $days,
            ];
        });

        return [
            'total' => $total,
            'count' => $rows->count(),
            'aging' => $aging,
            'top' => $enriched->take(5)->values(),
        ];
    }

    /**
     * Port of useAmanatHawlatOverview(): active personal-ledger people split
     * into "amanat" (positive balance -- they're owed/holding money for the
     * shop) vs "hawlat" (negative balance -- the shop owes them), plus the
     * top 5 by absolute balance.
     */
    public function amanatHawlatOverview(?string $uid): array
    {
        $shopId = $this->shop($uid);

        $rows = PersonalLedgerPerson::where('shop_id', $shopId)->where('status', 'active')
            ->get(['id', 'name', 'current_balance', 'status']);

        $totalAmanat = $rows->sum(fn ($p) => max(0, (float) $p->current_balance));
        $totalHawlat = $rows->sum(fn ($p) => max(0, -(float) $p->current_balance));

        $top = $rows->filter(fn ($p) => abs((float) $p->current_balance) > 0)
            ->sortByDesc(fn ($p) => abs((float) $p->current_balance))
            ->take(5)->values();

        return [
            'totalAmanat' => $totalAmanat,
            'totalHawlat' => $totalHawlat,
            'net' => $totalAmanat - $totalHawlat,
            'peopleCount' => $rows->count(),
            'activeCount' => $rows->filter(fn ($p) => abs((float) $p->current_balance) > 0)->count(),
            'top' => $top,
        ];
    }

    /** Port of useRecentPurchases(): last 5 purchases with supplier name. */
    public function recentPurchases(?string $uid): array
    {
        $shopId = $this->shop($uid);

        return Purchase::where('shop_id', $shopId)
            ->with('supplier:id,name')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'invoice_no', 'date', 'total_amount', 'due_amount', 'status', 'supplier_id'])
            ->map(function (Purchase $p) {
                $row = $p->toArray();
                // Laravel's `date` cast serializes to a full ISO datetime
                // (2026-01-05T00:00:00.000000Z) by default -- the original
                // Postgres/PostgREST response, and what the frontend expects,
                // is a plain YYYY-MM-DD string. Bug fix (deployment-layer,
                // not a behavior change): this method was never actually
                // reachable from any route until now, so it was never
                // exercised against real data before.
                $row['date'] = $p->date->toDateString();

                return $row;
            })
            ->all();
    }

    /**
     * Performance-only addition (not a port of any original Supabase RPC):
     * bundles accountsOverview() + customerDueOverview() + amanatHawlatOverview()
     * + recentPurchases() -- the four widgets the Dashboard page renders --
     * into a single response. Each sub-value is byte-for-byte identical to
     * what its own method already returns; this only collapses four separate
     * HTTP round trips (each previously a full page-dashboard query) into
     * one, to reduce request fan-out on worker-constrained shared hosting.
     * The frontend hooks for each of the four pieces now share this single
     * query (see useDashboardOverview.ts), so no consuming component needs
     * to change.
     */
    public function overviewBundle(?string $uid): array
    {
        return [
            'accounts' => $this->accountsOverview($uid),
            'customerDue' => $this->customerDueOverview($uid),
            'amanat' => $this->amanatHawlatOverview($uid),
            'recentPurchases' => $this->recentPurchases($uid),
        ];
    }

    /**
     * Performance-only addition (not a port of any original Supabase RPC):
     * replaces useDashboardData()'s unbounded full-table sales fetch --
     * every confirmed/partially_returned sale the shop has ever recorded,
     * paged through client-side via fetchAllRows() just to re-derive three
     * sums and a 6-row "recent sales" list by filtering in the browser --
     * with server-side aggregation. This was the single worst offender
     * found in this audit: an O(all-time sales) full scan on every single
     * Dashboard page load, every KPI-range click included, that only grows
     * slower as the shop accumulates more history. The three consumers
     * (`kpiSalesTotal`/`kpiGrossSales`/`kpiSalesDue`, the "Invoices" count
     * card, and the recent-sales list) are reproduced exactly; nothing in
     * the Dashboard UI changes.
     */
    public function kpiSalesBundle(?string $uid, string $range): array
    {
        $shopId = $this->shop($uid);
        $today = BdDate::today();
        $monthStart = Carbon::parse($today)->startOfMonth()->toDateString();
        $window = $this->kpiRangeWindow($range, $today);

        $kpiQuery = Sale::where('shop_id', $shopId)->whereIn('status', self::REVENUE_SALE_STATUSES);
        if ($window) {
            $kpiQuery->whereBetween('date', $window);
        }
        $kpi = $kpiQuery->selectRaw(
            'COALESCE(SUM(total_amount),0) as total, COALESCE(SUM(subtotal),0) as gross, COALESCE(SUM(due_amount),0) as due'
        )->first();

        // Same window, same original logic as useDashboardData()'s kpiExpenses
        // and kpiPurchaseDue queries -- both range-filtered, both previously
        // their own separate fetchAllRows() round trip.
        $expensesQuery = Expense::where('shop_id', $shopId);
        if ($window) {
            $expensesQuery->whereBetween('date', $window);
        }
        $expenses = (float) $expensesQuery->sum('amount');

        $purchaseDueQuery = Purchase::where('shop_id', $shopId)->whereIn('status', ['confirmed', 'received']);
        if ($window) {
            $purchaseDueQuery->whereBetween('date', $window);
        }
        $purchaseDue = (float) $purchaseDueQuery->sum('due_amount');

        $monthlyInvoiceCount = Sale::where('shop_id', $shopId)
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->where('date', '>=', $monthStart)
            ->count();

        $recentSales = Sale::where('shop_id', $shopId)
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->with('customer:id,name')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(6)
            ->get(['id', 'date', 'status', 'sale_type', 'subtotal', 'total_amount', 'paid_amount', 'due_amount', 'invoice_no', 'business_invoice_no', 'customer_id'])
            ->map(function (Sale $s) {
                $row = $s->toArray();
                // Same Laravel `date`-cast serialization bug as recentPurchases()
                // above -- fixed here before this method is ever wired to a route.
                $row['date'] = $s->date->toDateString();
                $row['customers'] = $s->customer ? ['name' => $s->customer->name] : null;
                unset($row['customer']);

                return $row;
            });

        return [
            'kpi' => [
                'total' => (float) $kpi->total,
                'gross' => (float) $kpi->gross,
                'due' => (float) $kpi->due,
                'expenses' => $expenses,
                'purchaseDue' => $purchaseDue,
            ],
            'monthlyInvoiceCount' => $monthlyInvoiceCount,
            'recentSales' => $recentSales->values(),
        ];
    }

    /**
     * Resolves the [start, end] inclusive date window for a KPI range key,
     * mirroring resolveKpiRange() in src/pages/Dashboard.tsx exactly
     * (Dhaka-local calendar days; 'all' => null, meaning no date filter).
     */
    private function kpiRangeWindow(string $range, string $today): ?array
    {
        $todayCarbon = Carbon::parse($today);

        return match ($range) {
            'today' => [$today, $today],
            'weekly' => [$todayCarbon->copy()->subDays(6)->toDateString(), $today],
            'monthly' => [$todayCarbon->copy()->startOfMonth()->toDateString(), $today],
            'yearly' => [$todayCarbon->copy()->startOfYear()->toDateString(), $today],
            default => null, // 'all' (and any unrecognized key, defensively)
        };
    }

    /**
     * Performance-only addition (not a port of any original Supabase RPC):
     * bundles useCounts() + useLegacyDashboardData.ts's four hooks
     * (usePurchaseDueTotal, useMonthlyBarChart, useRecentlyAddedProducts,
     * useTopSellingProducts) -- none of which depend on the KPI range
     * selector, so unlike kpiSalesBundle() this needs no parameters and can
     * be cached/shared as a single fixed query -- into one response.
     * Collapses 5 separate round trips into 1.
     */
    public function secondaryBundle(?string $uid): array
    {
        $shopId = $this->shop($uid);
        $today = BdDate::today();
        $startMtd = Carbon::parse($today)->startOfMonth()->toDateString();
        $endMtd = Carbon::parse($today)->endOfMonth()->toDateString();

        $counts = [
            'customers' => Customer::where('shop_id', $shopId)->where('status', 'active')->count(),
            'suppliers' => Supplier::where('shop_id', $shopId)->where('status', 'active')->count(),
            'purchasesMtd' => Purchase::where('shop_id', $shopId)->where('status', 'confirmed')
                ->whereBetween('date', [$startMtd, $endMtd])->count(),
        ];

        $purchaseDueTotal = (float) Purchase::where('shop_id', $shopId)
            ->whereIn('status', ['confirmed', 'received'])
            ->where('due_amount', '>', 0)
            ->sum('due_amount');

        $recentlyAddedProducts = Product::where('shop_id', $shopId)->where('status', 'active')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['id', 'item_code', 'name', 'model', 'selling_price', 'created_at']);

        return [
            'counts' => $counts,
            'purchaseDueTotal' => $purchaseDueTotal,
            'monthlyBarChart' => $this->monthlyBarChart($shopId, $today),
            'recentlyAddedProducts' => $recentlyAddedProducts,
            'topSellingProducts' => $this->topSellingProducts($shopId, $today),
        ];
    }

    /** Last 7 months of purchase/sales/expense totals, aggregated server-side. */
    private function monthlyBarChart(string $shopId, string $today): array
    {
        $months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        $todayCarbon = Carbon::parse($today);
        $buckets = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $todayCarbon->copy()->subMonths($i);
            $buckets[$d->format('Y-m')] = [
                'key' => $d->format('Y-m'),
                'label' => $months[$d->month - 1].','.$d->year,
                'purchase' => 0.0,
                'sales' => 0.0,
                'expense' => 0.0,
            ];
        }
        $from = array_key_first($buckets).'-01';
        $to = $todayCarbon->copy()->addMonth()->startOfMonth()->toDateString();

        // Aggregated server-side with GROUP BY instead of pulling every
        // individual sale/purchase/expense row of the 7-month window into
        // PHP just to sum them by month - same totals, far fewer rows over
        // the wire as transaction volume grows. (Measured: this method was
        // ~143ms avg / 300ms p95 against production data, the single
        // slowest part of the dashboard secondary bundle by a wide margin,
        // before this change - see deploy/probe-perf-measure.php.)
        $apply = function (string $field, $rows) use (&$buckets) {
            foreach ($rows as $r) {
                $k = $r->ym;
                if (isset($buckets[$k])) {
                    $buckets[$k][$field] += (float) $r->total;
                }
            }
        };

        $apply('sales', Sale::where('shop_id', $shopId)->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, SUM(total_amount) as total")
            ->groupBy('ym')->get());
        $apply('purchase', Purchase::where('shop_id', $shopId)->whereIn('status', ['confirmed', 'received'])
            ->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, SUM(total_amount) as total")
            ->groupBy('ym')->get());
        $apply('expense', Expense::where('shop_id', $shopId)
            ->whereBetween('date', [$from, $to])
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, SUM(amount) as total")
            ->groupBy('ym')->get());

        return array_values($buckets);
    }

    /** Top 10 selling products this month by quantity, with revenue -- one join query instead of chunked N+1 lookups. */
    private function topSellingProducts(string $shopId, string $today): array
    {
        $monthStart = Carbon::parse($today)->startOfMonth()->toDateString();

        $saleIds = Sale::where('shop_id', $shopId)
            ->whereIn('status', self::REVENUE_SALE_STATUSES)
            ->where('date', '>=', $monthStart)
            ->pluck('id');

        if ($saleIds->isEmpty()) {
            return [];
        }

        // Aggregated, sorted and limited to 10 in SQL instead of pulling
        // every sale_item row of the month into PHP just to group/sort them
        // - same per-product totals and same top-10-by-qty ordering, just
        // pushed down to the database. leftJoin (not join) so a sale item
        // whose product was later deleted still gets its own group, exactly
        // as the original PHP map kept every product_id regardless.
        $rows = DB::table('sale_items')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sale_items.sale_id', $saleIds)
            ->whereNotNull('sale_items.product_id')
            ->selectRaw('sale_items.product_id as product_id, products.name as name, products.model as model, SUM(sale_items.quantity) as qty, SUM(sale_items.total) as revenue')
            ->groupBy('sale_items.product_id', 'products.name', 'products.model')
            ->orderByDesc('qty')
            // Tiebreaker for equal qty, so the order is stable and
            // reproducible across requests (MySQL doesn't guarantee an
            // order among ties without one; the old PHP usort() had the
            // same ambiguity, driven by incidental row-fetch order).
            ->orderBy('sale_items.product_id')
            ->limit(10)
            ->get();

        return $rows->map(fn ($r) => [
            'product_id' => $r->product_id,
            'name' => trim(($r->name ?? 'Unknown').($r->model ? ' '.$r->model : '')),
            'qty' => (float) $r->qty,
            'revenue' => (float) $r->revenue,
        ])->values()->all();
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
