<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->string("batch_number", 64);
            $table->date("manufacturing_date")->nullable();
            $table->date("expiry_date")->nullable();
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("quantity_received") /* UNMAPPED pg type: numeric(14,3) */->default(0);
            $table->enum("status", ["active", "depleted", "expired", "archived"])->default("active");
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["shop_id"], "idx_inventory_batches_shop");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_batches');
    }
};
