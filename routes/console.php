<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Also run from web requests (RunServiceMaintenance); this covers a cron if one is ever set up.
Artisan::command('service:maintain', function () {
    $this->info(json_encode(app(\App\Services\Service\ServiceMaintenance::class)->run()));
})->purpose('Remove old service photos and send pickup reminders');

\Illuminate\Support\Facades\Schedule::command('service:maintain')->hourly();
