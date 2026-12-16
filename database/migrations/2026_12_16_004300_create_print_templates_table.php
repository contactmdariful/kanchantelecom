<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_templates', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->enum("kind", ["receipt", "label"]);
            $table->text("name");
            $table->boolean("is_active")->default(false);
            $table->boolean("is_default")->default(false);
            $table->json("config")->default("{}");
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["shop_id", "kind", "is_active"], "idx_pt_shop_kind_active");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_templates');
    }
};
