<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units_of_measure', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id")->nullable();
            $table->string("code", 32);
            $table->text("name");
            $table->boolean("is_builtin")->default(false);
            $table->text("status")->default("active");
            $table->timestampTz("archived_at", 0)->nullable();
            $table->uuid("archived_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units_of_measure');
    }
};
