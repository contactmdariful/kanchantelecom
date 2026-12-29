<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When the job reached its step, whether the customer was told, and the day they said they would come. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_jobs', function (Blueprint $t) {
            $t->dateTime('status_since')->nullable();
            $t->dateTime('ready_at')->nullable();
            $t->dateTime('informed_at')->nullable();
            $t->date('pickup_on')->nullable();
        });

        DB::table('service_jobs')->update(['status_since' => DB::raw('updated_at')]);
        DB::table('service_jobs')->whereIn('status', ['ready', 'not_repaired'])->update(['ready_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('service_jobs', function (Blueprint $t) {
            $t->dropColumn(['status_since', 'ready_at', 'informed_at', 'pickup_on']);
        });
    }
};
