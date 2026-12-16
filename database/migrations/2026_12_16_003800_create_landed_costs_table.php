<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landed_costs', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("grn_id");
            $table->enum("charge_type", ["freight", "customs", "transport", "other"]);
            $table->text("amount") /* UNMAPPED pg type: numeric(16,2) */;
            $table->enum("allocation_method", ["equal", "quantity", "cost_value"])->default("quantity");
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("grn_id")->references("id")->on("goods_receipts")->onDelete("cascade");
            $table->index(["grn_id"], "idx_lc_grn");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landed_costs');
    }
};
