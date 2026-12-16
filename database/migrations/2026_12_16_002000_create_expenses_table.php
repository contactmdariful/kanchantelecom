<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("category");
            $table->decimal("amount", 18, 2)->default(0);
            $table->date("date");
            $table->text("note")->nullable();
            $table->uuid("account_id");
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["account_id"], "idx_expenses_account");
            $table->index(["shop_id", "date"], "idx_expenses_shop_date");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
