<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Units added after the move to MySQL never got a stock-history row (the
 * Postgres trigger that wrote it had not been ported). Adds the missing rows
 * only; stock itself is not touched. Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $units = DB::table('stock_items as s')
                ->join('products as p', 'p.id', '=', 's.product_id')
                ->where('s.created_at', '>=', '2026-12-20 15:00:00')
                ->whereIn('s.status', ['in_stock', 'sold'])
                ->orderBy('s.created_at')->orderBy('s.id')
                ->get(['s.id', 's.shop_id', 's.product_id', 's.purchase_id', 's.cost_price', 's.created_at', 'p.has_expiry']);

            // Decide what is missing before inserting anything.
            $missing = $units->filter(function ($u) {
                if ($u->purchase_id && $u->has_expiry) {
                    return false;
                }

                return ! DB::table('inventory_ledger')
                    ->where('product_id', $u->product_id)
                    ->where('reference_id', $u->purchase_id ?: $u->id)
                    ->exists();
            });

            foreach ($missing as $u) {
                $previous = (float) (DB::table('inventory_ledger')
                    ->where('shop_id', $u->shop_id)->where('product_id', $u->product_id)
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->value('running_balance') ?? 0);

                DB::table('inventory_ledger')->insert([
                    'id' => (string) Str::uuid7(),
                    'shop_id' => $u->shop_id,
                    'product_id' => $u->product_id,
                    'txn_type' => $u->purchase_id ? 'purchase' : 'opening_stock',
                    'reference_type' => $u->purchase_id ? 'purchase' : 'stock_item',
                    'reference_id' => $u->purchase_id ?: $u->id,
                    'quantity_in' => 1,
                    'quantity_out' => 0,
                    'running_balance' => $previous + 1,
                    'unit_cost' => $u->cost_price ?? 0,
                    'total_cost' => $u->cost_price ?? 0,
                    'notes' => 'backfill: stock unit added without history',
                    'created_at' => $u->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('inventory_ledger')->where('notes', 'backfill: stock unit added without history')->delete();
    }
};
