<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_denial_logs', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->timestampTz("occurred_at", 0)->useCurrent();
            $table->uuid("user_id")->nullable();
            $table->uuid("shop_id")->nullable();
            $table->text("source")->default("client");
            $table->text("operation")->nullable();
            $table->text("resource")->nullable();
            $table->uuid("resource_id")->nullable();
            $table->text("error_code")->nullable();
            $table->text("reason")->nullable();

            $table->index(["occurred_at"], "idx_access_denial_logs_occurred");
            $table->index(["shop_id", "occurred_at"], "idx_access_denial_logs_shop");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_denial_logs');
    }
};
