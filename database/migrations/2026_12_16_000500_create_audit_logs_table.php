<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("user_id")->nullable();
            $table->text("action");
            $table->string("entity_type", 50);
            $table->uuid("entity_id")->nullable();
            $table->json("details")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["entity_type", "entity_id"], "idx_audit_entity");
            $table->index(["shop_id", "created_at"], "idx_audit_shop_created");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
