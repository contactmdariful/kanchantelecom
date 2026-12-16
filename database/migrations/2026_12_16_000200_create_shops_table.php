<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->string("code", 64);
            $table->text("name");
            $table->text("logo_url")->nullable();
            $table->text("phone")->nullable();
            $table->text("email")->nullable();
            $table->text("address")->nullable();
            $table->enum("status", ["active", "suspended", "archived"])->default("active");
            $table->text("currency")->default("BDT");
            $table->text("timezone")->default("Asia/Dhaka");
            $table->json("business_settings")->default("{}");
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->boolean("is_demo")->default(false);

            $table->unique(["code"], "shops_code_key");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shops');
    }
};
