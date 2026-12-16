<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Port of the Postgres bd_today() helper:
 *   SELECT (now() AT TIME ZONE 'Asia/Dhaka')::date
 * Used across many tables whose Postgres column default was bd_today()
 * (a default the Phase 1 schema-conversion generator could not translate
 * into a MySQL column default -- see docs/schema-conversion-notes.md,
 * "APP_MUST_SET_BD_DATE"). Every service that inserts into one of those
 * columns must call this explicitly, exactly like the business logic
 * below does for sales.date.
 */
class BdDate
{
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
