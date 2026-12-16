<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->uuid("user_id");
            $table->uuid("shop_id");
            $table->string("permission_key", 100);
            $table->boolean("granted")->default(true);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->primary(["permission_key", "shop_id", "user_id"]);

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};
