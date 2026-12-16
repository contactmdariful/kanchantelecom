<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("user_id");
            $table->text("full_name")->nullable();
            $table->text("phone")->nullable();
            $table->text("avatar_url")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->text("status")->default("active");
            $table->text("email")->nullable();
            $table->text("address")->nullable();
            $table->boolean("must_change_password")->default(false);
            $table->timestampTz("last_login_at", 0)->nullable();
            $table->timestampTz("password_changed_at", 0)->nullable();

            $table->unique(["user_id"], "profiles_user_id_key");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
