<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\Authz;
use Illuminate\Support\Facades\DB;

function out($k, $v) { echo "out: $k = " . json_encode($v) . "\n"; }

// Find a real shop-member user to simulate a real authenticated call.
$ur = DB::table('user_shop_roles')->where('status', 'active')->first();
if (!$ur) { out('error', 'no active user_shop_roles row found'); echo "DONE\n"; exit; }
$user = \App\Models\User::find($ur->user_id);
\Illuminate\Support\Facades\Auth::setUser($user);

$result = app(\App\Services\Audit\AccountReconciliationAuditService::class)->run($user->id);
out('total_accounts', count($result));
$variances = array_values(array_filter($result, fn($r) => abs($r['variance']) > 0.01));
out('accounts_with_variance', count($variances));
foreach (array_slice($variances, 0, 10) as $v) {
    out('variance_row', $v);
}
echo "DONE\n";
