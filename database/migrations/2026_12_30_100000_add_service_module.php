<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile / device servicing. Only new tables, plus one more value
 * ('technician') on the staff role list; no existing row or column changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A shop without a row here has servicing switched on.
        Schema::create('service_shop_settings', function (Blueprint $t) {
            $t->uuid('shop_id')->primary();
            $t->boolean('enabled')->default(true);
            $t->dateTime('updated_at')->nullable();
            $t->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
        });

        Schema::create('service_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id');
            $t->unsignedInteger('job_seq');
            $t->string('job_no', 20);
            $t->uuid('customer_id')->nullable();
            $t->string('customer_name', 150);
            $t->string('customer_phone', 20);
            $t->string('customer_address', 300)->nullable();
            $t->string('device', 150);
            $t->string('imei', 40)->nullable();
            $t->text('problem');
            $t->string('accessories', 300)->nullable();
            $t->string('shelf', 40)->nullable();
            $t->decimal('price', 12, 2)->default(0);
            $t->dateTime('promised_at')->nullable();
            $t->string('status', 24)->default('received');
            $t->text('status_note')->nullable();
            $t->uuid('technician_id')->nullable();
            $t->uuid('sale_id')->nullable();
            $t->decimal('advance_total', 12, 2)->default(0);
            $t->decimal('final_price', 12, 2)->nullable();
            $t->string('client_key', 60)->nullable();
            $t->uuid('received_by')->nullable();
            $t->uuid('closed_by')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('updated_at');
            $t->dateTime('closed_at')->nullable();
            $t->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $t->unique(['shop_id', 'job_seq']);
            $t->unique(['shop_id', 'client_key']);
            $t->index(['shop_id', 'status']);
            $t->index(['shop_id', 'customer_phone']);
        });

        Schema::create('service_job_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id');
            $t->uuid('job_id');
            $t->string('type', 24);
            $t->string('status', 24)->nullable();
            $t->text('note')->nullable();
            $t->decimal('amount', 12, 2)->nullable();
            $t->string('client_key', 60)->nullable();
            $t->uuid('user_id')->nullable();
            $t->dateTime('created_at');
            $t->unsignedBigInteger('seq');
            $t->foreign('job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $t->unique(['job_id', 'client_key']);
            $t->index(['job_id', 'seq']);
        });

        // One row per stock unit used on a job.
        Schema::create('service_job_parts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id');
            $t->uuid('job_id');
            $t->uuid('product_id');
            $t->uuid('variant_id')->nullable();
            $t->uuid('stock_item_id');
            $t->string('name', 255);
            $t->decimal('unit_cost', 12, 2)->default(0);
            $t->uuid('added_by')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('removed_at')->nullable();
            $t->uuid('removed_by')->nullable();
            $t->foreign('job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $t->index(['job_id', 'removed_at']);
        });

        DB::statement("ALTER TABLE `user_shop_roles` MODIFY COLUMN `role` enum('super_admin','shop_admin','manager','cashier','sales_staff','inventory_staff','accountant','organization_manager','accounts_manager','inventory_manager','auditor','support','technician') NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('service_job_parts');
        Schema::dropIfExists('service_job_events');
        Schema::dropIfExists('service_jobs');
        Schema::dropIfExists('service_shop_settings');
    }
};
