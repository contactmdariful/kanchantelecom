<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_drift_alerts', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("product_id");
            $table->text("received_qty") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("sold_qty") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("damaged_qty") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("returned_qty") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("expected_on_hand") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("actual_on_hand") /* UNMAPPED pg type: bigint(64,0) */;
            $table->text("delta") /* UNMAPPED pg type: bigint(64,0) */;
            $table->timestampTz("first_detected_at", 0)->useCurrent();
            $table->timestampTz("last_detected_at", 0)->useCurrent();
            $table->timestampTz("resolved_at", 0)->nullable();
            $table->uuid("resolved_by")->nullable();
            $table->text("resolve_note")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("product_id")->references("id")->on("products")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["shop_id", "resolved_at", "last_detected_at"], "idx_drift_shop_open");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_drift_alerts');
    }
};
