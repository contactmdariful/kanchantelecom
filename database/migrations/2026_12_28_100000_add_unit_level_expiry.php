<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expiry tracking per physical unit: each unit remembers its lot, so sold,
 * returned and damaged units drop out of the expiry lists by themselves.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'shelf_life_value')) {
            Schema::table('products', function (Blueprint $t) {
                $t->unsignedInteger('shelf_life_value')->nullable();
                $t->string('shelf_life_unit', 10)->nullable();
            });
        }
        foreach (['stock_items', 'purchase_items'] as $table) {
            if (! Schema::hasColumn($table, 'batch_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->uuid('batch_id')->nullable()->index();
                });
            }
        }

        // Link units of earlier expiry purchases to the lot recorded in the ledger.
        $rows = DB::table('inventory_ledger')
            ->where('reference_type', 'purchase')
            ->whereNotNull('batch_id')
            ->where('quantity_in', '>', 0)
            ->orderBy('created_at')->orderBy('id')
            ->get(['batch_id', 'product_id', 'reference_id', 'quantity_in']);

        foreach ($rows as $r) {
            $left = (int) $r->quantity_in - DB::table('stock_items')->where('batch_id', $r->batch_id)->count();
            if ($left > 0) {
                $ids = DB::table('stock_items')
                    ->where('purchase_id', $r->reference_id)->where('product_id', $r->product_id)
                    ->whereNull('batch_id')
                    ->orderBy('created_at')->orderBy('id')
                    ->limit($left)->pluck('id')->all();
                DB::table('stock_items')->whereIn('id', $ids)->update(['batch_id' => $r->batch_id]);
            }
            if (! DB::table('purchase_items')->where('batch_id', $r->batch_id)->exists()) {
                $item = DB::table('purchase_items')
                    ->where('purchase_id', $r->reference_id)->where('product_id', $r->product_id)
                    ->whereNull('batch_id')->orderBy('id')->value('id');
                if ($item) {
                    DB::table('purchase_items')->where('id', $item)->update(['batch_id' => $r->batch_id]);
                }
            }
        }
    }

    public function down(): void
    {
        // Columns are kept: dropping them would lose which lot each unit belongs to.
    }
};
