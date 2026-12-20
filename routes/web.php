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

    return Response::file($index, ['Content-Type' => 'text/html']);
};

Route::get('/', $serveSpa);
Route::get('/{any}', $serveSpa)->where('any', '^(?!api).*$');
