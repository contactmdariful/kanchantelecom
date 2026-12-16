<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_active_shop', function (Blueprint $table) {
            $table->uuid("user_id")->primary();
            $table->uuid("shop_id");
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_active_shop');
    }
};
