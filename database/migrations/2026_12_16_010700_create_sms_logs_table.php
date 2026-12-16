<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("recipient_name")->nullable();
            $table->text("recipient_phone");
            $table->enum("message_type", ["sale_confirmation", "due_reminder", "installment_reminder", "supplier_payment", "payment_received"])->nullable();
            $table->text("message_body");
            $table->text("related_module")->nullable();
            $table->uuid("related_id")->nullable();
            $table->enum("status", ["pending", "sent", "failed", "skipped"])->default("pending");
            $table->json("provider_response")->nullable();
            $table->text("error_message")->nullable();
            $table->uuid("sent_by")->nullable();
            $table->timestampTz("sent_at", 0)->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
            $table->index(["shop_id", "created_at"], "idx_sms_logs_shop_created");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
    }
};
