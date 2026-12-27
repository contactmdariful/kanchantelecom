<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner's SMS gateway and mail server, shared by all shops. One row.
 * Keys and passwords are stored encrypted. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('organization_settings')) {
            return;
        }
        Schema::create('organization_settings', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->boolean('sms_enabled')->default(false);
            $t->text('sms_api_key')->nullable();
            $t->string('sms_sender_id', 60)->nullable();
            $t->string('sms_api_url', 255)->nullable();
            $t->boolean('smtp_enabled')->default(false);
            $t->string('smtp_host', 191)->nullable();
            $t->unsignedInteger('smtp_port')->nullable();
            $t->string('smtp_encryption', 10)->default('tls'); // tls | ssl | none
            $t->string('smtp_username', 191)->nullable();
            $t->text('smtp_password')->nullable();
            $t->string('mail_from_address', 191)->nullable();
            $t->string('mail_from_name', 191)->nullable();
            $t->string('site_url', 255)->nullable();
            $t->uuid('updated_by')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_settings');
    }
};
