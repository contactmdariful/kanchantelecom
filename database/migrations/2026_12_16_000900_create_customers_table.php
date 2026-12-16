<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid("id")->primary();
            $table->uuid("shop_id");
            $table->text("name");
            $table->string("phone", 32);
            $table->text("alt_phone")->nullable();
            $table->text("whatsapp")->nullable();
            $table->text("address")->nullable();
            $table->text("nid")->nullable();
            $table->text("customer_type")->default("regular");
            $table->text("notes")->nullable();
            $table->timestampTz("created_at", 0)->useCurrent();
            $table->uuid("group_id")->nullable();
            $table->text("email")->nullable();
            $table->text("credit_limit") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("opening_balance") /* UNMAPPED pg type: numeric(14,2) */->default(0);
            $table->text("status")->default("active");
            $table->timestampTz("archived_at", 0)->nullable();
            $table->uuid("archived_by")->nullable();
            $table->timestampTz("updated_at", 0)->useCurrent();
            $table->boolean("is_system")->default(false);

            $table->foreign("group_id")->references("id")->on("customer_groups")->onDelete("set null");
            $table->foreign("shop_id")->references("id")->on("shops")->onDelete("restrict");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
