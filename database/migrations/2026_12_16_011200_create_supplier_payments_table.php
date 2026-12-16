<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("purchase_id");
            $table->uuid("supplier_id");
            $table->uuid("account_id")->nullable();
            $table->decimal("amount", 18, 2)->default(0);
            $table->date("date");
            $table->text("note")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("purchase_id")->references("id")->on("purchases")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->foreign("supplier_id")->references("id")->on("suppliers")->onDelete("restrict");
            $table->index(["purchase_id"], "idx_supplier_payments_purchase");
            $table->index(["supplier_id"], "idx_supplier_payments_supplier");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};
