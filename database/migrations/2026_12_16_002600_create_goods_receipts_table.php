<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("grn_number", 64);
            $table->uuid("po_id")->nullable();
            $table->uuid("supplier_id");
            $table->date("receive_date");
            $table->text("notes")->nullable();
            $table->enum("status", ["draft", "posted", "cancelled"])->default("posted");
            $table->text("subtotal") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("landed_cost_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("grand_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("po_id")->references("id")->on("purchase_orders")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->index(["po_id"], "idx_grn_po");
            $table->index(["supplier_id"], "idx_grn_supplier");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipts');
    }
};
