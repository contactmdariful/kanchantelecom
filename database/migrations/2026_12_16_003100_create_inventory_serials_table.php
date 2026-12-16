<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_serials', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->uuid("batch_id")->nullable();
            $table->string("serial_no", 100);
            $table->text("kind")->default("serial");
            $table->enum("status", ["available", "reserved", "sold", "returned", "damaged"])->default("available");
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->uuid("received_ref")->nullable();
            $table->uuid("sold_ref")->nullable();
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("batch_id")->references("id")->on("inventory_batches")->onDelete("set null");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["product_id"], "idx_inventory_serials_product");
            $table->index(["status"], "idx_inventory_serials_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_serials');
    }
};
