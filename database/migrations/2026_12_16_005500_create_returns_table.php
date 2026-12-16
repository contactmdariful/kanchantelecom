<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("sale_id")->nullable();
            $table->uuid("stock_item_id")->nullable();
            $table->uuid("customer_id")->nullable();
            $table->text("return_type")->default("refund");
            $table->text("reason");
            $table->decimal("refund_amount", 18, 2)->default(0);
            $table->uuid("refund_account_id")->nullable();
            $table->uuid("exchange_stock_item_id")->nullable();
            $table->text("status")->default("pending");
            $table->text("notes")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->enum("return_condition", ["good", "damaged", "scrap"])->default("good")->nullable();
            $table->decimal("exchange_value", 18, 2)->default(0)->nullable();
            $table->uuid("exchange_sale_id")->nullable();
            $table->decimal("total_return_value", 18, 2)->default(0)->nullable();
            $table->decimal("due_adjustment_amount", 18, 2)->default(0)->nullable();
            $table->text("return_no")->nullable();
            $table->boolean("is_deleted")->default(false)->nullable();
            $table->timestampTz("deleted_at", 0)->nullable();
            $table->string("business_return_no", 64)->nullable();

            $table->foreign("customer_id")->references("id")->on("customers")->onDelete("restrict");
            $table->foreign("exchange_sale_id")->references("id")->on("sales")->onDelete("restrict");
            $table->foreign("exchange_stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
            $table->foreign("refund_account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("sale_id")->references("id")->on("sales")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("stock_item_id")->references("id")->on("stock_items")->onDelete("restrict");
            $table->unique(["business_return_no"], "returns_business_return_no_key");
            $table->index(["sale_id"], "idx_returns_sale");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
