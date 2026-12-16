<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("stock_item_id")->nullable();
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->text("movement_type");
            $table->text("quantity") /* UNMAPPED pg type: integer(32,0) */->default(1);
            $table->text("reference_type")->default("");
            $table->uuid("reference_id")->nullable();
            $table->text("note")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("set null");
            $table->foreign("variant_id")->references("id")->on("product_variants")->onDelete("restrict");
            $table->index(["shop_id", "created_at"], "idx_sm_shop_created");
            $table->index(["stock_item_id"], "idx_stock_movements_stock_item");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
