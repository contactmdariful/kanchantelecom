<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_serials', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("grn_item_id");
            $table->uuid("serial_id");
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("grn_item_id")->references("id")->on("goods_receipt_items")->onDelete("cascade");
            $table->foreign("serial_id")->references("id")->on("inventory_serials")->onDelete("restrict");
            $table->index(["grn_item_id"], "idx_grs_grn_item");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_serials');
    }
};
