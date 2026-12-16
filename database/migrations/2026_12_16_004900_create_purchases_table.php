<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("supplier_id");
            $table->text("invoice_no")->default("");
            $table->date("date");
            $table->enum("status", ["draft", "confirmed", "cancelled", "received"])->default("draft");
            $table->decimal("total_amount", 18, 2)->default(0);
            $table->decimal("paid_amount", 18, 2)->default(0);
            $table->decimal("due_amount", 18, 2)->default(0);
            $table->text("memo_url")->nullable();
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("other_charges") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->text("overall_discount") /* UNMAPPED pg type: numeric(16,2) */->default(0);
            $table->uuid("payment_account_id")->nullable();
            $table->text("reference_no")->nullable();
            $table->string("idempotency_key", 100)->nullable();

            $table->foreign("payment_account_id")->references("id")->on("accounts")->onDelete("set null");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->index(["shop_id", "date"], "idx_purchases_shop_date");
            $table->index(["supplier_id"], "idx_purchases_supplier");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
