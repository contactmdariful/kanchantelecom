<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_ledger_transactions', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("person_id");
            $table->enum("transaction_type", ["deposit", "withdraw", "expense", "hawlat_given", "hawlat_received", "adjustment"]);
            $table->decimal("amount", 18, 2);
            $table->uuid("account_id");
            $table->text("payment_method")->nullable();
            $table->text("purpose")->nullable();
            $table->text("notes")->nullable();
            $table->decimal("balance_after", 18, 2)->default(0);
            $table->uuid("linked_transaction_id")->nullable();
            $table->text("sms_status")->default("none")->nullable();
            $table->text("attachment_url")->nullable();
            $table->text("status")->default("active");
            $table->text("void_reason")->nullable();
            $table->uuid("voided_by")->nullable();
            $table->date("date");
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("person_id")->references("id")->on("personal_ledger_people")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["person_id", "date"], "idx_plt_person");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_ledger_transactions');
    }
};
