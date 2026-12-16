<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('welcome_emails', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("user_id");
            $table->text("recipient_email");
            $table->text("recipient_name")->nullable();
            $table->text("shop_name");
            $table->text("login_url");
            $table->text("temp_password");
            $table->string("status", 32)->default("pending");
            $table->text("error")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("sent_at", 0)->nullable();
            $table->timestampTz("expires_at", 0)->nullable();
            $table->text("channel")->default("email");
            $table->text("sent_count") /* UNMAPPED pg type: integer(32,0) */->default(0);
            $table->timestampTz("last_sent_at", 0)->nullable();
            $table->timestampTz("accepted_at", 0)->nullable();
            $table->timestampTz("cancelled_at", 0)->nullable();
            $table->uuid("cancelled_by")->nullable();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->index(["status", "created_at"], "welcome_emails_status_idx");
            $table->index(["user_id"], "welcome_emails_user_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_emails');
    }
};
