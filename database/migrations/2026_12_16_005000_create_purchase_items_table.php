<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("purchase_id");
            $table->uuid("product_id");
            $table->uuid("variant_id")->nullable();
            $table->text("quantity") /* UNMAPPED pg type: integer(32,0) */->default(1);
            $table->decimal("unit_cost", 18, 2)->default(0);
            $table->decimal("total_cost", 18, 2)->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("discount") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("tax") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("subtotal") /* UNMAPPED pg type: numeric(16,2) */->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("purchase_id")->references("id")->on("purchases")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("variant_id")->references("id")->on("product_variants")->onDelete("restrict");
            $table->index(["product_id"], "idx_purchase_items_product");
            $table->index(["purchase_id"], "idx_purchase_items_purchase");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
