<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_roles', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("user_id");
            $table->enum("role", ["super_admin", "shop_admin", "manager", "cashier", "sales_staff", "inventory_staff", "accountant", "organization_manager", "accounts_manager", "inventory_manager", "auditor", "support"]);
            $table->timestampTz("created_at", 0)->useCurrent();

            $table->unique(["role", "user_id"], "global_roles_user_id_role_key");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_roles');
    }
};
