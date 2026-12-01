<?php

use App\Http\Middleware\EnsureActiveTenant;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/auth.php',
            __DIR__.'/../routes/settings.php',
            __DIR__.'/../routes/subscription.php',
            __DIR__.'/../routes/platform.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            EnsureUserIsActive::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Gateway memanggil endpoint ini tanpa cookie session.
        $middleware->validateCsrfTokens(except: [
            'billing/xendit/notify',
            'billing/midtrans/notify',
        ]);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'tenant.active' => EnsureActiveTenant::class,
            'platform' => EnsurePlatformAdmin::class,
        ]);

        // auth -> tenant -> tenant.active -> SubstituteBindings.
        $middleware->appendToPriorityList(AuthenticatesSessions::class, ResolveTenant::class);
        $middleware->appendToPriorityList(ResolveTenant::class, EnsureActiveTenant::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
