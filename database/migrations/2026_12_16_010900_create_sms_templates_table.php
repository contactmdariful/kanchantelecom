<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->enum("template_type", ["sale_confirmation", "due_reminder", "installment_reminder", "supplier_payment", "payment_received"]);
            $table->text("title");
            $table->text("body");
            $table->text("language")->default("en");
            $table->boolean("is_enabled")->default(true);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_templates');
    }
};
