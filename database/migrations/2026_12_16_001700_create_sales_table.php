<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("customer_id")->nullable();
            $table->string("invoice_no", 64)->default("");
            $table->date("date");
            $table->enum("sale_type", ["cash", "mobile_banking", "bank", "mixed", "due", "installment", "combo"])->default("cash");
            $table->enum("status", ["confirmed", "cancelled", "draft", "returned", "partially_returned"])->default("draft");
            $table->decimal("subtotal", 18, 2)->default(0);
            $table->decimal("discount_amount", 18, 2)->default(0);
            $table->decimal("total_amount", 18, 2)->default(0);
            $table->decimal("paid_amount", 18, 2)->default(0);
            $table->decimal("due_amount", 18, 2)->default(0);
            $table->text("payment_method")->nullable();
            $table->uuid("payment_account_id")->nullable();
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("customer_paid") /* UNMAPPED pg type: numeric(15,2) */->default(0)->nullable();
            $table->text("change_amount") /* UNMAPPED pg type: numeric(15,2) */->default(0)->nullable();
            $table->string("business_invoice_no", 64)->nullable();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("restrict");
            $table->foreign("payment_account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["customer_id"], "idx_sales_customer");
            $table->index(["date"], "idx_sales_date");
            $table->index(["shop_id", "created_at"], "idx_sales_shop_created");
            $table->index(["shop_id", "date"], "idx_sales_shop_date");
            $table->index(["status"], "idx_sales_status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
