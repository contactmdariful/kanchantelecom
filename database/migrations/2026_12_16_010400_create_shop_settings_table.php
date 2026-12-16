<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_settings', function (Blueprint $table) {
            $table->uuid("shop_id")->primary();
            $table->text("shop_name")->nullable();
            $table->text("business_name")->nullable();
            $table->text("contact_phone_1")->nullable();
            $table->text("contact_phone_2")->nullable();
            $table->text("contact_email")->nullable();
            $table->text("address_line1")->nullable();
            $table->text("address_line2")->nullable();
            $table->text("trade_license_no")->nullable();
            $table->text("bin_no")->nullable();
            $table->text("vat_no")->nullable();
            $table->text("currency_code")->default("BDT");
            $table->text("currency_symbol")->default("৳");
            $table->text("language")->default("en");
            $table->text("timezone")->default("Asia/Dhaka");
            $table->text("date_format")->default("DD/MM/YYYY");
            $table->text("number_format")->default("en-BD");
            $table->text("invoice_prefix")->default("INV-");
            $table->text("invoice_number_format")->default("{PREFIX}{YYYY}{MM}-{SEQ}");
            $table->text("receipt_footer")->nullable();
            $table->boolean("show_qr")->default(false);
            $table->boolean("show_barcode")->default(true);
            $table->text("receipt_width")->default("80mm");
            $table->text("default_tax_rate") /* UNMAPPED pg type: numeric(5,2) */->default(0);
            $table->text("tax_mode")->default("none");
            $table->text("default_discount_type")->default("flat");
            $table->text("default_discount_value") /* UNMAPPED pg type: numeric(12,2) */->default(0);
            $table->text("rounding_mode")->default("none");
            $table->text("rounding_precision") /* UNMAPPED pg type: integer(32,0) */->default(2);
            $table->uuid("default_customer_id")->nullable();
            $table->boolean("allow_hold_sale")->default(true);
            $table->text("default_payment_method")->default("cash");
            $table->json("pos_preferences")->default("{}");
            $table->boolean("email_notifications")->default(false);
            $table->json("email_recipients") /* was Postgres array */->default("{}");
            $table->boolean("low_stock_alert_enabled")->default(true);
            $table->boolean("purchase_alert_enabled")->default(false);
            $table->boolean("sms_enabled")->default(false);
            $table->text("sms_provider")->nullable();
            $table->text("logo_url")->nullable();
            $table->text("receipt_logo_url")->nullable();
            $table->text("theme_color")->default("#0EA5E9");
            $table->uuid("updated_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->text("default_expiry_alert_days") /* UNMAPPED pg type: integer(32,0) */->default(30);
            $table->text("default_supplier_return_window_days") /* UNMAPPED pg type: integer(32,0) */->default(7);
            $table->text("invoice_display_name")->nullable();
            $table->text("website")->nullable();
            $table->text("logo_path")->nullable();

            $table->foreign("default_customer_id")->references("id")->on("customers")->onDelete("set null");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_settings');
    }
};
