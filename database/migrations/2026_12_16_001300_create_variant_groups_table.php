<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variant_groups', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->text("ram")->nullable();
            $table->text("storage")->nullable();
            $table->text("version")->nullable();
            $table->text("capacity")->nullable();
            $table->decimal("purchase_price", 18, 2)->default(0);
            $table->decimal("selling_price", 18, 2)->default(0);
            $table->decimal("offer_price", 18, 2)->nullable();
            $table->text("sku_suffix")->nullable();
            $table->boolean("is_official")->default(true);
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_groups');
    }
};
