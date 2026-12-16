<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->uuid("stock_item_id")->nullable();
            $table->text("type");
            $table->text("quantity") /* UNMAPPED pg type: integer(32,0) */;
            $table->text("reference_type");
            $table->uuid("reference_id");
            $table->text("description")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent()->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("set null");
            $table->foreign("variant_id")->references("id")->on("product_variants")->onDelete("set null");
            $table->index(["product_id"], "idx_inventory_movements_product");
            $table->index(["shop_id", "created_at"], "idx_inventory_movements_shop_created");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
