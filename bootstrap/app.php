<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // A technician login is confined to servicing, on every API route.
        $middleware->appendToGroup('api', \App\Http\Middleware\RestrictTechnician::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\RunServiceMaintenance::class);
        // The data API must store what the form sent: an empty text box is '',
        // not NULL (PostgREST behaved this way).
        $middleware->convertEmptyStringsToNull(except: [
            fn (\Illuminate\Http\Request $r) => $r->is('api/db/query', 'api/db/rpc/atomic_batch'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
