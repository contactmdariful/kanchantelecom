<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_history', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("user_id");
            $table->text("export_type");
            $table->text("format");
            $table->text("filename");
            $table->date("from_date")->nullable();
            $table->date("to_date")->nullable();
            $table->text("row_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->json("metadata")->default("{}");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["shop_id", "created_at"], "idx_exports_shop_created");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_history');
    }
};
