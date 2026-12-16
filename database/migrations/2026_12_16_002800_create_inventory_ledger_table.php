<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_ledger', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->uuid("batch_id")->nullable();
            $table->uuid("serial_id")->nullable();
            $table->enum("txn_type", ["opening_stock", "purchase", "purchase_return", "sale", "sales_return", "stock_adjustment", "damage", "manual_correction", "transfer_in", "transfer_out"]);
            $table->string("reference_type", 50)->nullable();
            $table->uuid("reference_id")->nullable();
            $table->text("quantity_in") /* UNMAPPED pg type: numeric(14,3) */->default(0);
            $table->text("quantity_out") /* UNMAPPED pg type: numeric(14,3) */->default(0);
            $table->text("running_balance") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("total_cost") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("batch_id")->references("id")->on("inventory_batches")->onDelete("restrict");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["reference_type", "reference_id"], "idx_inv_ledger_reference");
            $table->index(["shop_id", "product_id", "created_at"], "idx_inv_ledger_shop_product_time");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_ledger');
    }
};
