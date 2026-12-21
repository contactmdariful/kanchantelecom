<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Sale;
use App\Models\Purchase;
use App\Models\PersonalLedgerTransaction;
use App\Models\Installment;
use App\Models\InstallmentPayment;

function out($k, $v) { echo "out: $k = " . json_encode($v) . "\n"; }

$s = Sale::withoutGlobalScopes()->orderByDesc('date')->first();
out('sale_date_toArray', $s ? $s->toArray()['date'] : null);

$p = Purchase::withoutGlobalScopes()->orderByDesc('date')->first();
out('purchase_date_toArray', $p ? $p->toArray()['date'] : null);

$plt = PersonalLedgerTransaction::withoutGlobalScopes()->orderByDesc('date')->first();
out('personal_ledger_tx_date_toArray', $plt ? $plt->toArray()['date'] : null);

$inst = Installment::withoutGlobalScopes()->orderByDesc('start_date')->first();
out('installment_start_date_toArray', $inst ? $inst->toArray()['start_date'] : null);
out('installment_end_date_toArray', $inst ? $inst->toArray()['end_date'] : null);

$ip = InstallmentPayment::withoutGlobalScopes()->orderByDesc('date')->first();
out('installment_payment_date_toArray', $ip ? $ip->toArray()['date'] : null);

echo "DONE\n";
