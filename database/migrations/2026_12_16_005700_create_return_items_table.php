<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("return_id");
            $table->uuid("stock_item_id")->nullable();
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->decimal("quantity", 18, 2)->default(1);
            $table->decimal("unit_price", 18, 2)->default(0);
            $table->enum("condition", ["good", "damaged", "scrap"])->default("good");
            $table->decimal("refund_amount", 18, 2)->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("sale_item_id")->nullable();
            $table->decimal("return_price", 18, 2)->default(0);
            $table->text("original_unit_cost") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("original_unit_revenue") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("cogs_reversal") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();
            $table->text("revenue_reversal") /* UNMAPPED pg type: numeric(12,2) */->default(0)->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("return_id")->references("id")->on("returns")->onDelete("cascade");
            $table->foreign("sale_item_id")->references("id")->on("sale_items")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
    }
};
