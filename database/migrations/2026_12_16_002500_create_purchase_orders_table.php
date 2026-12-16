<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("po_number", 64);
            $table->uuid("supplier_id");
            $table->date("order_date");
            $table->date("expected_delivery")->nullable();
            $table->text("currency")->default("BDT");
            $table->text("notes")->nullable();
            $table->enum("status", ["draft", "pending_approval", "approved", "partially_received", "fully_received", "cancelled"])->default("draft");
            $table->text("subtotal") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("discount_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("tax_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("grand_total") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->uuid("approved_by")->nullable();
            $table->timestampTz("approved_at", 0)->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->index(["shop_id", "status"], "idx_po_shop_status");
            $table->index(["supplier_id"], "idx_po_supplier");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
