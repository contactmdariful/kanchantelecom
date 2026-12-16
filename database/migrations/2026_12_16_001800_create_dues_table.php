<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("customer_id");
            $table->uuid("sale_id");
            $table->decimal("total_amount", 18, 2)->default(0);
            $table->decimal("paid_amount", 18, 2)->default(0);
            $table->decimal("remaining_amount", 18, 2)->default(0);
            $table->string("status", 32)->default("pending");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("restrict");
            $table->foreign("sale_id")->references("id")->on("sales")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["sale_id"], "idx_dues_sale");
            $table->index(["shop_id", "customer_id"], "idx_dues_shop_customer");
            $table->index(["shop_id", "status"], "idx_dues_shop_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dues');
    }
};
