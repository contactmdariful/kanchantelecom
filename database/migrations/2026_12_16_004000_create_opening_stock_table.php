<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_stock', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->text("opening_quantity") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("opening_unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->date("opening_date");
            $table->text("notes")->nullable();
            $table->uuid("ledger_id")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("ledger_id")->references("id")->on("inventory_ledger")->onDelete("restrict");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_stock');
    }
};
