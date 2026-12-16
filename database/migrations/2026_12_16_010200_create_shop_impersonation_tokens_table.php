<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_impersonation_tokens', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->string("token_hash", 128);
            $table->uuid("shop_id");
            $table->uuid("actor_user_id");
            $table->text("reason")->nullable();
            $table->timestampTz("expires_at", 0);
            $table->timestampTz("used_at", 0)->nullable();
            $table->uuid("session_id")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->unique(["token_hash"], "shop_impersonation_tokens_token_hash_key");
            $table->index(["actor_user_id"], "shop_impersonation_tokens_actor_idx");
            $table->index(["expires_at"], "shop_impersonation_tokens_expires_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_impersonation_tokens');
    }
};
