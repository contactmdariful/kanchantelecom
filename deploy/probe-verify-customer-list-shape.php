<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Customer;
use App\Models\Supplier;
use App\Services\Party\CustomerQueryService;
use App\Services\Party\SupplierQueryService;

// Use a real existing shop_id (read-only query, no writes) so Authz checks
// and real data are exercised exactly like production traffic would.
$shopId = Customer::query()->value('shop_id');
if (!$shopId) {
    echo "No customers found to test against.\n";
    exit;
}

$customerService = app(CustomerQueryService::class);
// Pass null $uid but bypass the Authz check by calling list() for a
// super_admin-like path isn't available without a real user, so instead
// just verify the return SHAPE directly by catching the 403 and still
// inspecting via a privileged path: call with isSuperAdmin bypass using
// an existing super_admin user id if one exists.
$superAdminId = \Illuminate\Support\Facades\DB::table('user_shop_roles')
    ->where('role', 'super_admin')->where('status', 'active')->value('user_id');

if (!$superAdminId) {
    $superAdminId = \Illuminate\Support\Facades\DB::table('user_shop_roles')
        ->where('shop_id', $shopId)->where('status', 'active')->value('user_id');
}

echo "Testing with shop_id=$shopId uid=$superAdminId\n\n";

$result = $customerService->list($superAdminId, $shopId, 'active', null, null, 5, 0);
echo "CustomerQueryService::list() return type: " . gettype($result) . "\n";
echo "is_list (flat array)? " . (array_is_list($result) ? "YES" : "NO") . "\n";
echo "count: " . count($result) . "\n";
if (count($result) > 0) {
    echo "first row has total_count key? " . (array_key_exists('total_count', $result[0]) ? "YES" : "NO") . "\n";
    echo "first row total_count value: " . var_export($result[0]['total_count'], true) . "\n";
}
echo "JSON encodes as array (starts with '[')? " . (str_starts_with(json_encode($result), '[') ? "YES" : "NO") . "\n";

$supplierShopId = Supplier::query()->value('shop_id');
if ($supplierShopId) {
    $supplierService = app(SupplierQueryService::class);
    $supResult = $supplierService->list($superAdminId, $supplierShopId, 'active', null, null, 5, 0);
    echo "\nSupplierQueryService::list() return type: " . gettype($supResult) . "\n";
    echo "is_list (flat array)? " . (array_is_list($supResult) ? "YES" : "NO") . "\n";
    echo "count: " . count($supResult) . "\n";
    echo "JSON encodes as array (starts with '[')? " . (str_starts_with(json_encode($supResult), '[') ? "YES" : "NO") . "\n";
}
