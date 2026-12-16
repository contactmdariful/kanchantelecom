<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("name");
            $table->text("company_name")->nullable();
            $table->string("phone", 32);
            $table->text("address")->nullable();
            $table->text("product_type")->nullable();
            $table->text("notes")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("category_id")->nullable();
            $table->text("email")->nullable();
            $table->text("payment_terms")->nullable();
            $table->text("payment_terms_days") /* UNMAPPED pg type: integer(32,0) */->nullable();
            $table->text("opening_balance") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("status")->default("active");
            $table->timestampTz("archived_at", 0)->nullable();
            $table->uuid("archived_by")->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("category_id")->references("id")->on("supplier_categories")->onDelete("set null");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
