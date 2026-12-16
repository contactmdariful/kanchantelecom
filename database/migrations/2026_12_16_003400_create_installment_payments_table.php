<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_payments', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("installment_id");
            $table->decimal("amount", 18, 2)->default(0);
            $table->date("date");
            $table->uuid("account_id")->nullable();
            $table->text("note")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("installment_id")->references("id")->on("installments")->onDelete("cascade");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_payments');
    }
};
