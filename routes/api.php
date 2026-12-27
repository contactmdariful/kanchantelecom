<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DbController;
use App\Http\Controllers\Api\EdgeFunctionController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PersonalLedgerController;
use App\Http\Controllers\Api\PurchasesController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ReturnsController;
use App\Http\Controllers\Api\SalesController;
use App\Http\Controllers\Api\StorageController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

// Supabase Edge Functions equivalent (`supabase.functions.invoke(name, ...)`).
// Deliberately public (matches the originals' `verify_jwt: false` config) -
// each function checks the caller's own auth/role itself when it needs to,
// the same way the Deno originals did with the request's bearer token.
// `sign-in-with-identifier` in particular MUST be reachable with no token
// at all, since it IS the login call.
Route::post('/functions/{name}', [EdgeFunctionController::class, 'invoke']);

// `supabase.storage.from(bucket)...` equivalent (see
// App\Services\Storage\ObjectStorageService for why this exists - file
// storage was never ported from Supabase Storage at all until this route).
// The streaming route is deliberately public: its Laravel `signed`
// middleware validates a one-time, time-limited signature baked into the
// URL itself (createSignedUrl()'s whole point is a link usable with no
// bearer token, e.g. in a plain <img src>), so it must sit outside
// auth:sanctum rather than behind it.
Route::get('/storage/{bucket}/stream/{path}', [StorageController::class, 'stream'])
    ->where('path', '.*')
    ->middleware('signed')
    ->name('storage.stream');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/storage/{bucket}/upload', [StorageController::class, 'upload']);
    Route::post('/storage/{bucket}/remove', [StorageController::class, 'remove']);
    Route::get('/storage/{bucket}/list', [StorageController::class, 'list']);
    Route::post('/storage/{bucket}/sign', [StorageController::class, 'sign']);
    Route::post('/storage/{bucket}/sign-batch', [StorageController::class, 'signBatch']);

    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/data-version', fn () => ['version' => \App\Services\DataVersion::current()]);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/active-shop', [AuthController::class, 'setActiveShop']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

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
