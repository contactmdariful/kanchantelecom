<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("name", 191);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("logo_url")->nullable();
            $table->text("status")->default("active");
            $table->timestampTz("archived_at", 0)->nullable();
            $table->uuid("archived_by")->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->unique(["name", "shop_id"], "brands_shop_id_name_key");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
