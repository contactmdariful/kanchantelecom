<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->uuid("variant_group_id")->nullable();
            $table->string("color", 50)->nullable();
            $table->string("ram", 30)->nullable();
            $table->string("storage", 30)->nullable();
            $table->text("version")->nullable();
            $table->text("capacity")->nullable();
            $table->boolean("is_official")->default(true);
            $table->text("sku_suffix")->nullable();
            $table->decimal("price_override", 18, 2)->nullable();
            $table->decimal("purchase_price_override", 18, 2)->nullable();
            $table->string("status", 30)->default("active");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("variant_group_id")->references("id")->on("variant_groups")->onDelete("cascade");
            $table->index(["variant_group_id"], "idx_pv_group");
            $table->index(["product_id", "ram", "storage", "color", "status"], "idx_pv_lookup");
            $table->index(["status"], "idx_pv_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
