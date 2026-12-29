<?php

namespace App\Http\Middleware;

use App\Services\Service\ServiceMaintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The hosting has no scheduled job set up, so while the app is in use the
 * maintenance runs once an hour, after a reply has been sent.
 */
class RunServiceMaintenance
{
    public function handle(Request $request, Closure $next)
    {
        if (! app()->runningUnitTests() && rescue(fn () => Cache::add('service-maintenance', 1, 3600), false)) {
            \Illuminate\Support\defer(fn () => rescue(fn () => app(ServiceMaintenance::class)->run()));
        }

        return $next($request);
    }
}
