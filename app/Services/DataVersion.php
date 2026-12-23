<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A stamp that changes whenever business data changes. Browsers poll it and
 * reload their lists only then (there is no websocket server on this hosting).
 */
class DataVersion
{
    private const KEY = 'data-version';

    /** Housekeeping writes that happen on ordinary reads. */
    private const IGNORE = '/\b(cache|cache_locks|sessions|personal_access_tokens|jobs|job_batches|failed_jobs|access_denial_logs|rpc_error_logs|migrations)\b/i';

    private static bool $dirty = false;

    public static function watch(): void
    {
        DB::listen(function ($query) {
            if (preg_match('/^\s*(insert|update|delete|replace)\b[^(]*?[`"\s](\w+)[`"]?/i', $query->sql)
                && ! preg_match(self::IGNORE, Str::before(Str::before($query->sql, ' set '), '('))) {
                self::$dirty = true;
            }
        });

        // After the response, so the change is committed before anyone re-reads.
        app()->terminating(fn () => self::flush());
    }

    public static function flush(): void
    {
        if (self::$dirty) {
            self::$dirty = false;
            Cache::forever(self::KEY, (string) Str::uuid());
        }
    }

    public static function current(): string
    {
        return (string) Cache::get(self::KEY, '0');
    }
}
