<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("stock_item_id");
            $table->uuid("customer_id")->nullable();
            $table->date("claim_date");
            $table->text("issue_description");
            $table->text("resolution")->nullable();
            $table->text("status")->default("pending");
            $table->date("resolved_date")->nullable();
            $table->text("notes")->nullable();
            $table->text("service_center")->nullable();
            $table->date("received_date")->nullable();
            $table->decimal("repair_cost", 18, 2)->default(0);
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
    }
};
