<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installments', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("customer_id");
            $table->uuid("sale_id");
            $table->decimal("total_amount", 18, 2)->default(0);
            $table->decimal("down_payment", 18, 2)->default(0);
            $table->decimal("remaining_amount", 18, 2)->default(0);
            $table->text("installment_count") /* UNMAPPED pg type: integer(32,0) */->default(1);
            $table->decimal("monthly_amount", 18, 2)->default(0);
            $table->date("start_date");
            $table->date("end_date")->nullable();
            $table->text("guarantor_name")->nullable();
            $table->text("guarantor_phone")->nullable();
            $table->text("guarantor_nid")->nullable();
            $table->text("guarantor_address")->nullable();
            $table->text("status")->default("active");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("restrict");
            $table->foreign("sale_id")->references("id")->on("sales")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
    }
};
