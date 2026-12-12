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
        // Match previous api group: Sanctum stateful SPA requests
        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);
        $middleware->appendToGroup('api', [
            \App\Http\Middleware\EnsureAccountsApiCaller::class,
        ]);

        // Custom middleware aliases used throughout routes/controllers
        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'signed' => \App\Http\Middleware\ValidateSignature::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'checkRole' => \App\Http\Middleware\CheckRole::class,
            'manager.staff' => \App\Http\Middleware\EnsureManagerStaff::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'system.ops' => \App\Http\Middleware\EnsureSystemOpsUnlocked::class,
            'xbox.enabled' => \App\Http\Middleware\EnsureXboxEnabled::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
