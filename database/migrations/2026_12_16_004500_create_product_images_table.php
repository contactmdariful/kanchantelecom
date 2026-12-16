<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->text("storage_path");
            $table->boolean("is_cover")->default(false);
            $table->text("display_order") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("created_by")->nullable();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["product_id"], "idx_product_images_product");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};
