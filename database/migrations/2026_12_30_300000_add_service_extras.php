<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Customer status link, screen lock, device photos, pickup reminders and
 * optional technician commission. Only adds columns and tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_jobs', function (Blueprint $t) {
            $t->string('track_token', 32)->nullable()->unique();
            $t->text('lock_code')->nullable();
            $t->text('lock_pattern')->nullable();
            $t->dateTime('reminded_at')->nullable();
            $t->unsignedTinyInteger('reminder_count')->default(0);
            $t->decimal('commission', 12, 2)->nullable();
        });

        foreach (DB::table('service_jobs')->pluck('id') as $id) {
            DB::table('service_jobs')->where('id', $id)->update(['track_token' => Str::random(20)]);
        }

        // The picture is a file; the row stays after the file is removed.
        Schema::create('service_job_photos', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('shop_id');
            $t->uuid('job_id');
            $t->string('path', 200);
            $t->unsignedInteger('size');
            $t->uuid('added_by')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('deleted_at')->nullable();
            $t->foreign('job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $t->index(['job_id', 'deleted_at']);
        });

        // No row: the technician gets no commission.
        Schema::create('service_commissions', function (Blueprint $t) {
            $t->uuid('shop_id');
            $t->uuid('user_id');
            $t->string('type', 10);
            $t->decimal('value', 12, 2);
            $t->dateTime('updated_at')->nullable();
            $t->primary(['shop_id', 'user_id']);
            $t->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_commissions');
        Schema::dropIfExists('service_job_photos');
        Schema::table('service_jobs', function (Blueprint $t) {
            $t->dropColumn(['track_token', 'lock_code', 'lock_pattern', 'reminded_at', 'reminder_count', 'commission']);
        });
    }
};
