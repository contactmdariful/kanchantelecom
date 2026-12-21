<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\UserShopRole;
use App\Services\Catalog\ProductFoundationBundleService;
use App\Services\PersonalLedger\PersonalLedgerBundleService;
use App\Services\Reports\DashboardOverviewService;
use Illuminate\Support\Facades\DB;

function timeIt(string $label, int $iterations, callable $fn) {
    $times = [];
    for ($i = 0; $i < $iterations; $i++) {
        $start = microtime(true);
        $fn();
        $times[] = (microtime(true) - $start) * 1000;
    }
    sort($times);
    $avg = array_sum($times) / count($times);
    $p95 = $times[(int) floor(count($times) * 0.95)] ?? end($times);
    printf("%-40s avg=%.1fms  min=%.1fms  max=%.1fms  p95=%.1fms\n", $label, $avg, min($times), max($times), $p95);
}

// Pick a real shop + user with a role, to exercise realistic auth/scope checks.
$role = UserShopRole::query()->first();
if (!$role) {
    echo "No UserShopRole rows found - cannot run realistic probes.\n";
    exit(1);
}
$shopId = $role->shop_id;
$userId = $role->user_id;
echo "Using shop_id={$shopId} user_id={$userId}\n\n";

$n = 20;

timeIt('ProductFoundationBundleService (cold-ish)', $n, function () use ($shopId, $userId) {
    DB::connection()->disableQueryLog();
    app(ProductFoundationBundleService::class)->bundle($userId, $shopId);
});

timeIt('PersonalLedgerBundleService', $n, function () {
    app(PersonalLedgerBundleService::class)->bundle();
});

timeIt('DashboardOverviewService::kpiSalesBundle(today)', $n, function () use ($userId) {
    app(DashboardOverviewService::class)->kpiSalesBundle($userId, 'today');
});

timeIt('DashboardOverviewService::secondaryBundle', $n, function () use ($userId) {
    app(DashboardOverviewService::class)->secondaryBundle($userId);
});

// Raw query counts for context
DB::enableQueryLog();
app(ProductFoundationBundleService::class)->bundle($userId, $shopId);
$log1 = DB::getQueryLog();
DB::flushQueryLog();
app(PersonalLedgerBundleService::class)->bundle();
$log2 = DB::getQueryLog();
echo "\nProductFoundationBundleService issued " . count($log1) . " SQL queries\n";
echo "PersonalLedgerBundleService issued " . count($log2) . " SQL queries\n";

DB::flushQueryLog();
app(DashboardOverviewService::class)->kpiSalesBundle($userId, 'today');
$log3 = DB::getQueryLog();
echo "DashboardOverviewService::kpiSalesBundle issued " . count($log3) . " SQL queries\n";

DB::flushQueryLog();
app(DashboardOverviewService::class)->secondaryBundle($userId);
$log4 = DB::getQueryLog();
echo "DashboardOverviewService::secondaryBundle issued " . count($log4) . " SQL queries\n";


echo "\n--- secondaryBundle full JSON (for before/after correctness diff) ---\n";
echo json_encode(app(DashboardOverviewService::class)->secondaryBundle($userId), JSON_PRETTY_PRINT) . "\n";
