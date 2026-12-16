<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("grn_id");
            $table->uuid("po_item_id")->nullable();
            $table->uuid("product_id");
            $table->text("quantity_received") /* UNMAPPED pg type: numeric(14,3) */;
            $table->text("unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("effective_unit_cost") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->uuid("batch_id")->nullable();
            $table->uuid("ledger_id")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("batch_id")->references("id")->on("inventory_batches")->onDelete("set null");
            $table->foreign("grn_id")->references("id")->on("goods_receipts")->onDelete("cascade");
            $table->foreign("ledger_id")->references("id")->on("inventory_ledger")->onDelete("set null");
            $table->foreign("po_item_id")->references("id")->on("purchase_order_items")->onDelete("set null");
            $table->foreign("product_id")->references("id")->on("products")->onDelete("restrict");
            $table->index(["grn_id"], "idx_gri_grn");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
    }
};
