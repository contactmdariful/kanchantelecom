<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ui_events', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id")->nullable();
            $table->uuid("user_id")->nullable();
            $table->string("event", 100);
            $table->json("props")->default("{}");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->index(["event", "created_at"], "ui_events_event_created_idx");
            $table->index(["shop_id", "created_at"], "ui_events_shop_created_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ui_events');
    }
};
