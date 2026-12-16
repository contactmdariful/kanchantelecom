<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("return_number", 64);
            $table->uuid("supplier_id");
            $table->uuid("grn_id")->nullable();
            $table->text("reason")->nullable();
            $table->enum("status", ["draft", "posted", "cancelled"])->default("posted");
            $table->text("total_amount") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->uuid("purchase_id")->nullable();
            $table->timestampTz("deleted_at", 0)->nullable();
            $table->uuid("deleted_by")->nullable();
            $table->text("settlement_type")->default("credit_due");
            $table->uuid("refund_account_id")->nullable();
            $table->text("return_value") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("replacement_value") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("net_adjustment") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("credit_applied") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("cash_refund_amount") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("notes")->nullable();
            $table->timestampTz("posted_at", 0)->nullable();
            $table->timestampTz("cancelled_at", 0)->nullable();
            $table->uuid("cancelled_by")->nullable();
            $table->string("idempotency_key", 100)->nullable();

            $table->foreign("grn_id")->references("id")->on("goods_receipts")->onDelete("restrict");
            $table->foreign("purchase_id")->references("id")->on("purchases")->onDelete("restrict");
            $table->foreign("refund_account_id")->references("id")->on("accounts")->onDelete("set null");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->index(["supplier_id"], "idx_pret_supplier");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_returns');
    }
};
