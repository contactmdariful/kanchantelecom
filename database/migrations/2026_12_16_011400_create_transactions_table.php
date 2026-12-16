<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("account_id");
            $table->enum("type", ["credit", "debit"]);
            $table->decimal("amount", 18, 2)->default(0);
            $table->string("reference_type", 50)->nullable();
            $table->uuid("reference_id")->nullable();
            $table->text("description")->nullable();
            $table->date("date");
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->text("note")->nullable();
            $table->string("status", 32)->default("active");
            $table->text("void_reason")->nullable();
            $table->uuid("voided_by")->nullable();
            $table->timestampTz("voided_at", 0)->nullable();
            $table->timestampTz("edited_at", 0)->nullable();
            $table->text("edit_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->uuid("reversal_of")->nullable();
            $table->uuid("created_by")->nullable();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["account_id", "status"], "idx_transactions_account_status");
            $table->index(["reference_type", "reference_id"], "idx_transactions_ref_type_id");
            $table->index(["shop_id", "date"], "idx_transactions_shop_date");
            $table->index(["shop_id", "account_id", "date"], "idx_tx_shop_account_date");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
