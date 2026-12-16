<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_staff_profiles', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->uuid("user_id");
            $table->string("employee_code", 64)->nullable();
            $table->text("department")->nullable();
            $table->text("designation")->nullable();
            $table->date("join_date")->nullable();
            $table->date("termination_date")->nullable();
            $table->text("notes")->nullable();
            $table->text("status")->default("active");
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->unique(["employee_code", "shop_id"], "shop_staff_profiles_shop_id_employee_code_key");
            $table->unique(["shop_id", "user_id"], "shop_staff_profiles_shop_id_user_id_key");
            $table->index(["shop_id"], "idx_shop_staff_profiles_shop");
            $table->index(["user_id"], "idx_shop_staff_profiles_user");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_staff_profiles');
    }
};
