<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_automation_rules', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->enum("rule_type", ["sale_confirmation", "due_reminder", "installment_reminder", "supplier_payment", "payment_received"]);
            $table->boolean("is_enabled")->default(false);
            $table->text("trigger_days") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->text("repeat_days") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->boolean("stop_when_paid")->default(true);
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_automation_rules');
    }
};
