<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("sale_id");
            $table->uuid("product_id")->nullable();
            $table->uuid("variant_id")->nullable();
            $table->uuid("stock_item_id")->nullable();
            $table->text("quantity") /* UNMAPPED pg type: integer(32,0) */->default(1);
            $table->decimal("unit_price", 18, 2)->default(0);
            $table->decimal("discount", 18, 2)->default(0);
            $table->decimal("total", 18, 2)->default(0);
            $table->boolean("is_extra_line")->default(false);
            $table->text("extra_line_label")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("extra_line_kind")->nullable();
            $table->text("extra_line_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("calculation_source")->nullable();
            $table->text("product_name")->nullable();
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("total_cost") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("gross_amount") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("discount_amount") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("net_amount") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("profit_amount") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("cost_status")->default("verified")->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("sale_id")->references("id")->on("sales")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
            $table->foreign("variant_id")->references("id")->on("product_variants")->onDelete("restrict");
            $table->index(["product_id"], "idx_sale_items_product_id");
            $table->index(["sale_id"], "idx_sale_items_sale_id");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
