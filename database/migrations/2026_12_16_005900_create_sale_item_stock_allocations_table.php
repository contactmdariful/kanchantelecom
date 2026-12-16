<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_item_stock_allocations', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("sale_id");
            $table->uuid("sale_item_id");
            $table->uuid("stock_item_id");
            $table->decimal("unit_cost", 18, 2)->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("sale_id")->references("id")->on("sales")->onDelete("cascade");
            $table->foreign("sale_item_id")->references("id")->on("sale_items")->onDelete("cascade");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
            $table->index(["sale_id"], "idx_sisa_sale");
            $table->index(["sale_item_id"], "idx_sisa_sale_item");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_item_stock_allocations');
    }
};
