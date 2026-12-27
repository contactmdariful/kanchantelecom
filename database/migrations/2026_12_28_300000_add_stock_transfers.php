<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moving stock between shops. Additive: two new tables and one more value
 * ("transferred") a stock unit can have. No existing row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `stock_items` MODIFY COLUMN `status` enum('in_stock','sold','returned','damaged','reserved','service_pending','scrapped','transferred') NOT NULL DEFAULT 'in_stock'");

        if (! Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('transfer_no', 20)->unique();
                $t->uuid('from_shop_id')->index();
                $t->uuid('to_shop_id')->index();
                $t->string('status', 20)->default('sent'); // sent | received | cancelled
                $t->unsignedInteger('total_qty')->default(0);
                $t->decimal('total_cost', 18, 2)->default(0);
                $t->text('note')->nullable();
                $t->uuid('sent_by')->nullable();
                $t->timestamp('sent_at')->useCurrent();
                $t->uuid('received_by')->nullable();
                $t->timestamp('received_at')->nullable();
                $t->uuid('cancelled_by')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->text('cancel_reason')->nullable();
            });
        }

        if (! Schema::hasTable('stock_transfer_items')) {
            Schema::create('stock_transfer_items', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('transfer_id')->index();
                $t->uuid('stock_item_id')->index();
                $t->uuid('received_stock_item_id')->nullable();
                $t->uuid('from_product_id')->index();
                $t->uuid('to_product_id')->nullable()->index();
                $t->string('product_name', 500);
                $t->string('variant_label', 191)->nullable();
                $t->string('identifier', 100)->nullable();
                $t->decimal('cost_price', 18, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        // Kept: the records say where stock went.
    }
};
