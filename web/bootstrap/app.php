<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use App\Http\Middleware\EnsureStationToken;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\RedirectIfPasswordChangeRequired;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Each module owns its own route file under web/routes/, grouped by URL prefix:
            // - /api/station/* : Python capture worker -> Laravel scan ingestion (X-Station-Token)
            Route::middleware('api')->prefix('api/station')
                ->group(base_path('routes/gate_station.php'));
            // - /gate/*        : Guard monitor & student display pages + polling JSON endpoints
            Route::middleware(['web', 'auth'])->prefix('gate')
                ->group(base_path('routes/gate_guard.php'));
            // - /dashboard/*   : Role home redirect, admin/faculty dashboards & print reports
            Route::middleware(['web', 'auth'])->prefix('dashboard')
                ->group(base_path('routes/reports.php'));
            // - /accounts/*    : User management, RBAC permission overrides & audit log
            Route::middleware(['web', 'auth'])->prefix('accounts')
                ->group(base_path('routes/accounts.php'));
            // - /logs/*        : Filterable school entry/exit logs & schedule lateness view
            Route::middleware(['web', 'auth'])->prefix('logs')
                ->group(base_path('routes/logs.php'));
            // - /events/*      : Event scheduling, payment marking, approval letters & faculty attendance
            Route::middleware(['web', 'auth'])->prefix('events')
                ->group(base_path('routes/events.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureAccountIsActive::class,
            RedirectIfPasswordChangeRequired::class,
        ]);
        $middleware->alias(['station' => EnsureStationToken::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
