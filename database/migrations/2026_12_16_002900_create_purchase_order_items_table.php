<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("po_id");
            $table->uuid("product_id");
            $table->text("quantity") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("discount") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("tax") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("line_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("quantity_received") /* UNMAPPED pg type: numeric(14,3) */->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("po_id")->references("id")->on("purchase_orders")->onDelete("cascade");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->index(["po_id"], "idx_poi_po");
            $table->index(["product_id"], "idx_poi_product");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
