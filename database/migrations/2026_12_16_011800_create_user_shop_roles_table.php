<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_shop_roles', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("user_id");
            $table->uuid("shop_id");
            $table->enum("role", ["super_admin", "shop_admin", "manager", "cashier", "sales_staff", "inventory_staff", "accountant", "organization_manager", "accounts_manager", "inventory_manager", "auditor", "support"]);
            $table->enum("status", ["active", "suspended", "revoked"])->default("active");
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->uuid("template_id")->nullable();
            $table->uuid("assigned_by")->nullable();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->foreign("template_id")->references("id")->on("shop_role_templates")->onDelete("set null");
            $table->unique(["role", "shop_id", "user_id"], "user_shop_roles_user_id_shop_id_role_key");
            $table->index(["assigned_by"], "idx_user_shop_roles_assigned_by");
            $table->index(["user_id", "shop_id", "status"], "idx_user_shop_roles_user_shop_status");
            $table->index(["shop_id"], "idx_usr_shop");
            $table->index(["user_id"], "idx_usr_user");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_shop_roles');
    }
};
