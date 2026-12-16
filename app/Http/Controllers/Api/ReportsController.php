<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reports\AccountStatementService;
use App\Services\Reports\DashboardOverviewService;
use App\Services\Reports\DueAgingReportService;
use App\Services\Reports\ProfitSummaryReportService;
use App\Services\Reports\SalesSummaryReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Phase 4: read-only reporting/dashboard endpoints. Replaces the Supabase
 * RPCs and direct table reads the frontend's report pages and dashboard
 * hooks used to call. One endpoint per original query/RPC, kept 1:1 with
 * the frontend's own data-fetching granularity (see each Service's
 * docblock for its exact Postgres/React source) so Phase 6 rewiring stays
 * mechanical. Priority order implemented this phase: dashboard overview,
 * sales summary, profit summary (COGS), account statement, due aging.
 * Remaining ~15 lower-priority reports (Stock Valuation, Daily Closing,
 * Expense Report, Cash Flow, Transactions, Account-Wise, Account
 * Reconciliation, Customers, Customer Ledger, Supplier Ledger, Supplier
 * Items, Installment Overdue, Dead Stock, Brand Stock, IMEI Report,
 * Warranty, Damage, Staff Performance, Stock Reconciliation, Purchase
 * Summary) are documented as not-yet-ported in docs/schema-conversion-notes.md.
 */
class ReportsController extends Controller
{
    public function dashboardSales(Request $request, DashboardOverviewService $service)
    {
        return $this->handle(fn () => $service->salesOverview($request->user()?->id));
    }

    public function dashboardAccounts(Request $request, DashboardOverviewService $service)
    {
        return $this->handle(fn () => $service->accountsOverview($request->user()?->id));
    }

    public function dashboardCustomerDues(Request $request, DashboardOverviewService $service)
    {
        return $this->handle(fn () => $service->customerDueOverview($request->user()?->id));
    }

    public function dashboardAmanatHawlat(Request $request, DashboardOverviewService $service)
    {
        return $this->handle(fn () => $service->amanatHawlatOverview($request->user()?->id));
    }

    public function dashboardRecentPurchases(Request $request, DashboardOverviewService $service)
    {
        return $this->handle(fn () => $service->recentPurchases($request->user()?->id));
    }

    public function salesSummary(Request $request, SalesSummaryReportService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $request->query()));
    }

    public function profitSales(Request $request, ProfitSummaryReportService $service)
    {
        return $this->handle(fn () => $service->sales(
            $request->user()?->id,
            (string) $request->query('date_from'),
            (string) $request->query('date_to'),
        ));
    }

    public function profitSaleItemsWithCogs(Request $request, ProfitSummaryReportService $service)
    {
        return $this->handle(fn () => $service->saleItemsWithCogs(
            $request->user()?->id,
            (string) $request->query('date_from'),
            (string) $request->query('date_to'),
        ));
    }

    public function accountOpeningBalance(Request $request, string $account, AccountStatementService $service)
    {
        return $this->handle(fn () => [
            'openingBalance' => $service->openingBalance(
                $request->user()?->id,
                $account,
                (string) $request->query('as_of_date'),
            ),
        ]);
    }

    public function accountDailySummary(Request $request, string $account, AccountStatementService $service)
    {
        return $this->handle(fn () => $service->dailySummary(
            $request->user()?->id,
            $account,
            (string) $request->query('date_from'),
            (string) $request->query('date_to'),
        ));
    }

    public function dueAging(Request $request, DueAgingReportService $service)
    {
        return $this->handle(fn () => $service->run($request->user()?->id, $request->query()));
    }

    private function handle(\Closure $run)
    {
        try {
            return response()->json($run());
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
