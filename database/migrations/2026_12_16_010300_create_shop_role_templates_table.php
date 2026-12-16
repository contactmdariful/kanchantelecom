<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_role_templates', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->string("name", 191);
            $table->text("description")->nullable();
            $table->enum("base_role", ["super_admin", "shop_admin", "manager", "cashier", "sales_staff", "inventory_staff", "accountant", "organization_manager", "accounts_manager", "inventory_manager", "auditor", "support"])->nullable();
            $table->json("capabilities")->default("{}");
            $table->boolean("is_system")->default(false);
            $table->uuid("created_by")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->timestampTz("updated_at", 0)->useCurrent();

            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("cascade");
            $table->unique(["name", "shop_id"], "shop_role_templates_shop_id_name_key");
            $table->index(["shop_id"], "idx_shop_role_templates_shop");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_role_templates');
    }
};
