<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Services bought for a job that are never in stock (online unlock, outside work). Adds one table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_job_extras', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id');
            $t->uuid('job_id');
            $t->string('name', 150);
            $t->decimal('cost', 12, 2);     // what the shop pays
            $t->decimal('charge', 12, 2);   // what is kept from the customer for it; inside the agreed price
            $t->uuid('account_id')->nullable(); // only when the cost was taken out of an account here
            $t->string('client_key', 60)->nullable();
            $t->uuid('added_by')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('removed_at')->nullable();
            $t->uuid('removed_by')->nullable();
            $t->foreign('job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $t->index(['job_id', 'removed_at']);
            $t->index(['shop_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_job_extras');
    }
};
