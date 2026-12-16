<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("return_id");
            $table->uuid("product_id");
            $table->text("quantity") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->uuid("batch_id")->nullable();
            $table->uuid("serial_id")->nullable();
            $table->uuid("ledger_id")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("purchase_item_id")->nullable();
            $table->uuid("source_purchase_id")->nullable();
            $table->uuid("stock_item_id")->nullable();
            $table->uuid("variant_id")->nullable();
            $table->text("condition")->default("good");

            $table->foreign("batch_id")->references("id")->on("inventory_batches")->onDelete("set null");
            $table->foreign("ledger_id")->references("id")->on("inventory_ledger")->onDelete("set null");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("purchase_item_id")->references("id")->on("purchase_items")->onDelete("restrict");
            $table->foreign("return_id")->references("id")->on("purchase_returns")->onDelete("cascade");
            $table->foreign("serial_id")->references("id")->on("inventory_serials")->onDelete("set null");
            $table->foreign("source_purchase_id")->references("id")->on("purchases")->onDelete("set null");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("set null");
            $table->index(["return_id"], "idx_pri_return");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
    }
};
