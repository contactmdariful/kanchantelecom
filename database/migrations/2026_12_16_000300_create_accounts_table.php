<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("name");
            $table->enum("account_type", ["mobile_banking", "bank", "cash", "other", "mobile_recharge"])->default("cash");
            $table->text("provider_name")->nullable();
            $table->text("account_number")->nullable();
            $table->text("holder_name")->nullable();
            $table->decimal("opening_balance", 18, 2)->default(0);
            $table->date("opening_date");
            $table->decimal("current_balance", 18, 2)->default(0);
            $table->text("status")->default("active");
            $table->text("notes")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
