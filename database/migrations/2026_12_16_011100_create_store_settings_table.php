<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->text("store_name")->default("Kanchan Telecom");
            $table->text("store_address")->default("");
            $table->text("store_address_2")->default("");
            $table->text("phone_1")->default("");
            $table->text("phone_2")->default("");
            $table->text("email")->default("");
            $table->text("logo_url")->default("");
            $table->boolean("show_logo")->default(true);
            $table->boolean("show_warranty_message")->default(true);
            $table->boolean("show_thank_you")->default(true);
            $table->text("custom_footer")->default("Powered by KT Management Software");
            $table->text("receipt_width")->default("80mm");
            $table->text("warranty_message")->default("Exchange/return accepted within warranty period");
            $table->text("thank_you_message")->default("🙏 Thank you! Please visit again.");
            $table->text("currency_symbol")->default("৳");
            $table->text("low_stock_threshold") /* UNMAPPED pg type: integer(32,0) */->default(1);
            $table->text("default_payment_method")->default("cash");
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->text("timezone")->default("Asia/Dhaka")->nullable();

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};
