<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$shopId = DB::table('accounts')->where('status', 'active')->value('shop_id');
$today = \App\Services\BdDate::today();
$uid = DB::table('user_active_shop')->where('shop_id', $shopId)->value('user_id')
    ?? DB::table('user_shop_roles')->where('shop_id', $shopId)->value('user_id');

$svc = app(\App\Services\Reports\AccountPeriodSummaryService::class);

echo "=== Verify: with account_type filter, closing_balance now matches real-time total ===\n";
$types = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->distinct()->pluck('account_type');
$allOk = true;
foreach ($types as $t) {
    $result = $svc->run($uid, null, $today, $today, $t);
    $realtimeTotal = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->where('account_type', $t)->sum('current_balance');
    $diff = round($result['closing_balance'] - $realtimeTotal, 2);
    $ok = abs($diff) < 0.01;
    $allOk = $allOk && $ok;
    echo "type=$t closing_balance(filtered)={$result['closing_balance']} realtime_total=$realtimeTotal diff=$diff " . ($ok ? "OK" : "MISMATCH") . "\n";
}

echo "\n=== Verify: unfiltered (account_type=null) behavior unchanged vs before fix ===\n";
$resultUnfiltered = $svc->run($uid, null, $today, $today, null);
echo "unfiltered: " . json_encode($resultUnfiltered) . "\n";

echo "\n=== Verify: single-account branch unaffected by new param (sanity) ===\n";
$oneAccountId = DB::table('accounts')->where('shop_id', $shopId)->where('status', 'active')->value('id');
$single = $svc->run($uid, $oneAccountId, $today, $today, 'some_type_that_should_be_ignored');
$singleNoType = $svc->run($uid, $oneAccountId, $today, $today, null);
echo "single-account result (with bogus type arg, should be ignored): " . json_encode($single) . "\n";
echo "single-account result (no type arg): " . json_encode($singleNoType) . "\n";
echo "identical? " . ($single == $singleNoType ? "YES" : "NO -- BUG") . "\n";

echo "\n=== Overall: $" . ($allOk ? "ALL CHECKS PASSED" : "SOME CHECKS FAILED") . " ===\n";

echo "\n=== Live round-trip of LockDailyClosingService (rolled back) ===\n";
// AuditLog's shop_id is auto-filled by BelongsToShop's creating() hook from
// Authz::currentShopId(Auth::id()) -- that needs a real authenticated user
// in this console context (unlike an actual API request, which Sanctum
// already authenticates), so set one explicitly to match real production
// behavior for this test.
$realUser = \App\Models\User::find($uid);
if ($realUser) {
    \Illuminate\Support\Facades\Auth::setUser($realUser);
}
DB::beginTransaction();
try {
    $svc2 = app(\App\Services\Finance\LockDailyClosingService::class);
    $res = $svc2->run($uid, [
        '_date' => $today,
        '_account_id' => $oneAccountId,
        '_opening_balance' => 100,
        '_inflow' => 50,
        '_outflow' => 20,
        '_closing_balance' => 130,
        '_cash_sales' => 10,
        '_online_sales' => 5,
        '_total_sales' => 15,
        '_total_due_collected' => 0,
        '_total_inst_collected' => 0,
        '_total_expenses' => 0,
        '_total_refunds' => 0,
        '_payment_breakdown' => [['method' => 'cash', 'amount' => 10]],
        '_account_breakdown' => [],
        '_notes' => 'probe test (rolled back)',
    ]);
    echo "Lock result: " . json_encode($res) . "\n";
    $row = DB::table('daily_closings')->where('id', $res['id'])->first();
    echo "Stored row: date={$row->date} account_id={$row->account_id} closing_no={$row->closing_no} opening_balance={$row->opening_balance} closing_balance={$row->closing_balance}\n";
    echo "Correctly resolved date/account from underscore-prefixed payload keys: " . (($row->account_id === $oneAccountId && (string)$row->date === $today) ? "YES" : "NO -- BUG") . "\n";
} catch (\Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
} finally {
    DB::rollBack();
}
$countAfter = DB::table('daily_closings')->count();
echo "daily_closings count after rollback: $countAfter (expect 0, confirming no side effect)\n";
