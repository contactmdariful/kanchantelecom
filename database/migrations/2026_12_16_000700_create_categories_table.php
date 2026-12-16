<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("name", 191);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("parent_id")->nullable();
            $table->text("display_order") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->text("status")->default("active");
            $table->timestampTz("archived_at", 0)->nullable();
            $table->uuid("archived_by")->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->unique(["name", "shop_id"], "categories_shop_id_name_key");
            $table->index(["shop_id", "parent_id"], "idx_categories_shop_parent");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
