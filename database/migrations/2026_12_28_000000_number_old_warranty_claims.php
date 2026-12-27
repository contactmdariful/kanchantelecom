<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Claims made before the workflow had no tracking number. Fills only the empty ones. */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $missing = DB::table('warranty_claims')
                ->where(fn ($q) => $q->whereNull('claim_no')->orWhere('claim_no', ''))
                ->orderBy('created_at')->orderBy('id')->get(['id', 'shop_id']);
            $last = [];
            foreach ($missing as $claim) {
                $last[$claim->shop_id] ??= DB::table('warranty_claims')->where('shop_id', $claim->shop_id)
                    ->where('claim_no', 'like', 'WC-%')->pluck('claim_no')
                    ->map(fn ($n) => (int) substr($n, 3))->max() ?? 0;
                $n = ++$last[$claim->shop_id];
                DB::table('warranty_claims')->where('id', $claim->id)
                    ->update(['claim_no' => 'WC-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT)]);
            }
        });
    }

    public function down(): void
    {
        // Numbers may already be printed on slips; keep them.
    }
};
