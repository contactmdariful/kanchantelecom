<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_impersonation_sessions', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("actor_user_id");
            $table->timestampTz("started_at", 0)->useCurrent();
            $table->timestampTz("ended_at", 0)->nullable();
            $table->text("duration_seconds") /* UNMAPPED pg type: integer(32,0) */->nullable();
            $table->text("ip")->nullable();
            $table->text("user_agent")->nullable();
            $table->text("reason")->nullable();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["actor_user_id", "started_at"], "shop_impersonation_sessions_actor_idx");
            $table->index(["shop_id", "started_at"], "shop_impersonation_sessions_shop_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_impersonation_sessions');
    }
};
