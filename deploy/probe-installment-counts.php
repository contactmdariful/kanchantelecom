<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

function out($k, $v) { echo "out: $k = " . json_encode($v) . "\n"; }

out('installments_count', DB::table('installments')->count());
out('installment_payments_count', DB::table('installment_payments')->count());
$sample = DB::table('installments')->first();
out('installments_sample', $sample);

echo "DONE\n";
