<?php

use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Route;

// Serves the dokan-managment React SPA's built output (copied into
// public/ alongside Laravel's own index.php - see deploy notes in
// docs/frontend-rewiring-notes.md "Phase 9 - frontend deploy"). Any real
// static asset (public/assets/*.js, favicon, etc.) is served directly by
// Apache via public/.htaccess's `RewriteCond %{REQUEST_FILENAME} !-f`
// check and never reaches this route at all. This route only fires for
// client-side routes (e.g. /dashboard, /pos) that have no matching file.
//
// The `{any}` pattern is constrained with a negative lookahead so it can
// never match an `api/...` path, regardless of route-registration order
// relative to routes/api.php (which is mounted under /api).
$serveSpa = function () {
    $index = public_path('index.html');
    if (! file_exists($index)) {
        return view('welcome');
    }

    // This route is PHP-routed (not a raw static-file hit, since "/" has no
    // literal file of that name for Apache/LiteSpeed's `-f` check to match),
    // so public/.htaccess's no-cache rule for index.html -- which only
    // covers requests for the literal file -- never applies here. Without
    // an explicit no-cache header on the RESPONSE ITSELF, LiteSpeed's page
    // cache (LSCache) was caching this dynamic response and serving a
    // stale build to every visitor of "/" (and any client-side route
    // falling through to the {any} catch-all below) for hours after each
    // deploy, regardless of the file on disk actually changing -- this was
    // the real, bigger half of the "need to clear cache to see updates"
    // complaint (the direct-static-asset no-cache headers in .htaccess
    // were never the part serving most visitors' first request).
    return Response::file($index, ['Content-Type' => 'text/html'])
        ->setCache(['no_cache' => true, 'no_store' => true, 'must_revalidate' => true, 'private' => true]);
};

// The customer's status page from the slip's QR code; no session, no cookies.
Route::get('/s/{token}', \App\Http\Controllers\ServiceStatusController::class)
    ->where('token', '[A-Za-z0-9]{16,32}')
    ->middleware('throttle:60,1')
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);

Route::get('/', $serveSpa);
Route::get('/{any}', $serveSpa)->where('any', '^(?!api).*$');
