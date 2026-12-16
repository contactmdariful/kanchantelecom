<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_replacements', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("return_id");
            $table->uuid("return_item_id")->nullable();
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->text("quantity") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->uuid("stock_item_id")->nullable();
            $table->text("imei1")->nullable();
            $table->text("serial_number")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("return_id")->references("id")->on("purchase_returns")->onDelete("cascade");
            $table->foreign("return_item_id")->references("id")->on("purchase_return_items")->onDelete("set null");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("set null");
            $table->index(["return_id"], "idx_prr_return");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_replacements');
    }
};
