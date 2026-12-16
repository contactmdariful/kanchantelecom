<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rpc_error_logs', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->string("rpc_name", 100);
            $table->text("step")->nullable();
            $table->uuid("shop_id")->nullable();
            $table->uuid("user_id")->nullable();
            $table->text("sqlstate")->nullable();
            $table->text("error_message")->nullable();
            $table->text("error_detail")->nullable();
            $table->text("error_hint")->nullable();
            $table->text("context")->nullable();
            $table->json("payload")->nullable();

            $table->index(["rpc_name", "created_at"], "idx_rpc_error_logs_rpc_created");
            $table->index(["shop_id", "created_at"], "idx_rpc_error_logs_shop_created");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rpc_error_logs');
    }
};
