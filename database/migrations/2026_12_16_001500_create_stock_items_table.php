<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->string("imei1", 32)->nullable();
            $table->string("imei2", 32)->nullable();
            $table->string("serial_number", 100)->nullable();
            $table->string("barcode", 100)->default("");
            $table->enum("status", ["in_stock", "sold", "returned", "damaged", "reserved", "service_pending", "scrapped"])->default("in_stock");
            $table->uuid("purchase_id")->nullable();
            $table->uuid("sale_id")->nullable();
            $table->decimal("cost_price", 18, 2)->default(0);
            $table->date("warranty_start_date")->nullable();
            $table->date("warranty_end_date")->nullable();
            $table->text("color")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("label_printed_at", 0)->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("variant_id")->references("id")->on("product_variants")->onDelete("restrict");
            $table->index(["purchase_id"], "idx_stock_items_purchase");
            $table->index(["shop_id", "created_at"], "idx_stock_items_shop_created");
            $table->index(["product_id"], "idx_stock_product");
            $table->index(["shop_id", "status"], "idx_stock_shop_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_items');
    }
};
