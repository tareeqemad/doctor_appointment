<?php

use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveBookingClinic;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\ResolvePatientLink;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveOrganization::class,
            'booking' => ResolveBookingClinic::class,
            'patient-link' => ResolvePatientLink::class,
            'platform' => EnsurePlatformStaff::class,
        ]);

        // The clinic must be known before route-model binding and permission checks run.
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolveOrganization::class);

        $middleware->web(append: [
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            // Pages hold patient data: never keep them in the browser or a proxy cache (back button included).
            'cache.headers:no_store;private',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
