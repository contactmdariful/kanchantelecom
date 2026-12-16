<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DbController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PersonalLedgerController;
use App\Http\Controllers\Api\PurchasesController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ReturnsController;
use App\Http\Controllers\Api\SalesController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/active-shop', [AuthController::class, 'setActiveShop']);

    Route::post('/sales/pos', [SalesController::class, 'completePosSale']);
    Route::post('/sales/{sale}/cancel', [SalesController::class, 'cancelSale']);
    Route::post('/sales/{sale}/edit-financial', [SalesController::class, 'editSaleFinancial']);

    Route::post('/sales/{sale}/collect-due', [FinanceController::class, 'collectSaleDue']);
    Route::post('/customers/{customer}/collect-bulk-due', [FinanceController::class, 'collectCustomerBulkDue']);
    Route::post('/due-collections/{collection}/reverse', [FinanceController::class, 'reverseDueCollection']);
    Route::post('/due-collections/{collection}/change-account', [FinanceController::class, 'changeDueCollectionAccount']);
    Route::post('/sale-transactions/{transaction}/change-account', [FinanceController::class, 'changeSalePaymentAccount']);

    Route::post('/cash-transactions', [FinanceController::class, 'postCashTransaction']);
    Route::post('/cash-transactions/{transaction}/void', [FinanceController::class, 'voidCashTransaction']);

    Route::post('/expenses', [FinanceController::class, 'postExpense']);
    Route::post('/expenses/{expense}', [FinanceController::class, 'updateExpense']);
    Route::post('/expenses/{expense}/void', [FinanceController::class, 'voidExpense']);

    Route::post('/inventory/adjust', [InventoryController::class, 'adjustStock']);
    Route::post('/inventory/opening-stock', [InventoryController::class, 'setOpeningStock']);
    Route::post('/inventory/mark-damaged', [InventoryController::class, 'markItemDamaged']);
    Route::post('/inventory/scrap-damaged', [InventoryController::class, 'scrapDamagedItem']);

    Route::post('/personal-ledger/transactions', [PersonalLedgerController::class, 'create']);
    Route::post('/personal-ledger/transactions/{transaction}/edit', [PersonalLedgerController::class, 'edit']);
    Route::post('/personal-ledger/transactions/{transaction}/void', [PersonalLedgerController::class, 'void']);

    Route::post('/purchases/{purchase}/cancel', [PurchasesController::class, 'cancel']);
    Route::post('/purchases/{purchase}/edit', [PurchasesController::class, 'edit']);

    Route::post('/returns/process', [ReturnsController::class, 'processReturnExchange']);
    Route::post('/returns/{returnId}/void', [ReturnsController::class, 'voidReturnExchange']);

    // Phase 4: reports/dashboard (read-only)
    Route::get('/reports/dashboard/sales', [ReportsController::class, 'dashboardSales']);
    Route::get('/reports/dashboard/accounts', [ReportsController::class, 'dashboardAccounts']);
    Route::get('/reports/dashboard/customer-dues', [ReportsController::class, 'dashboardCustomerDues']);
    Route::get('/reports/dashboard/amanat-hawlat', [ReportsController::class, 'dashboardAmanatHawlat']);
    Route::get('/reports/dashboard/recent-purchases', [ReportsController::class, 'dashboardRecentPurchases']);

    Route::get('/reports/sales-summary', [ReportsController::class, 'salesSummary']);

    Route::get('/reports/profit-summary/sales', [ReportsController::class, 'profitSales']);
    Route::get('/reports/profit-summary/sale-items-cogs', [ReportsController::class, 'profitSaleItemsWithCogs']);

    Route::get('/reports/accounts/{account}/opening-balance', [ReportsController::class, 'accountOpeningBalance']);
    Route::get('/reports/accounts/{account}/daily-summary', [ReportsController::class, 'accountDailySummary']);

    Route::get('/reports/due-aging', [ReportsController::class, 'dueAging']);

    // Phase 6: generic query/RPC shim backing the frontend's
    // supabase.from()/.rpc() compatibility layer. See
    // app/Services/Db/ and docs/frontend-rewiring-notes.md.
    Route::post('/db/query', [DbController::class, 'query']);
    Route::post('/db/rpc/{function}', [DbController::class, 'rpc']);
});
