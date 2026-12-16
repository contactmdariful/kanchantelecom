<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_banking_services', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("service_type");
            $table->uuid("account_id");
            $table->decimal("amount", 18, 2)->default(0);
            $table->decimal("charge", 18, 2)->default(0);
            $table->decimal("commission", 18, 2)->default(0);
            $table->text("customer_mobile")->nullable();
            $table->text("txid")->nullable();
            $table->date("date");
            $table->text("note")->nullable();
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("account_id")->references("id")->on("accounts")->onDelete("restrict");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_banking_services');
    }
};
