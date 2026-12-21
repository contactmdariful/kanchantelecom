<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$uid = \Illuminate\Support\Facades\DB::table('user_active_shop')->value('user_id');
$shopId = \Illuminate\Support\Facades\DB::table('user_active_shop')->where('user_id', $uid)->value('shop_id');
echo "uid=$uid shopId=$shopId\n";

$svc = app(\App\Services\Catalog\ProductFoundationBundleService::class);
$result = $svc->bundle($uid, $shopId);
echo "categories: ".count($result['categories'])."\n";
foreach (array_slice($result['categories']->toArray(), 0, 3) as $c) { echo "  - {$c->name}\n"; }
echo "brands: ".count($result['brands'])."\n";
foreach (array_slice($result['brands']->toArray(), 0, 3) as $b) { echo "  - {$b->name}\n"; }
echo "units: ".count($result['units'])."\n";
foreach (array_slice($result['units']->toArray(), 0, 5) as $u) { echo "  - {$u->name} (builtin=".($u->is_builtin?'1':'0').")\n"; }
