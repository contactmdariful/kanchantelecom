<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_settings', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->boolean("is_enabled")->default(false);
            $table->text("provider_name")->default("Bulk SMS BD");
            $table->text("api_base_url")->default("http://bulksmsbd.net/api/smsapi");
            $table->text("api_key")->nullable();
            $table->text("sender_id")->nullable();
            $table->text("default_country_code")->default("+880");
            $table->decimal("low_balance_threshold", 18, 2)->default(50)->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->unique(["shop_id"], "sms_settings_shop_id_key");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_settings');
    }
};
