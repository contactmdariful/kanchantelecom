<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$svc = app(\App\Services\PersonalLedger\PersonalLedgerBundleService::class);
$result = $svc->bundle();
echo "people: ".count($result['people'])."\n";
foreach (array_slice($result['people']->toArray(), 0, 5) as $p) {
  echo "  - {$p['name']} bal={$p['current_balance']} status={$p['status']}\n";
}
echo "summary:\n";
foreach ($result['summary'] as $k => $v) { echo "  $k = $v\n"; }
