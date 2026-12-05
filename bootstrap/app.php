<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceIdempotency;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\EnsureScreenUnlocked;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepHostsApart;
use App\Http\Middleware\RequireOwnPassword;
use App\Http\Middleware\ResolveApiClient;
use App\Http\Middleware\ResolveBookingClinic;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\ResolvePatientLink;
use App\Http\Middleware\ResolvePortalClinic;
use App\Http\Middleware\ResolveSmsClinic;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseClinicPeopleWord;
use App\Http\Responses\ApiError;
use App\Http\Responses\ErrorPage;
use App\Services\Pulse\ToolDenied;
use App\Support\Database\DatabaseRefusal;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveOrganization::class,
            'booking' => ResolveBookingClinic::class,
            'sms-webhook' => ResolveSmsClinic::class,
            'patient-link' => ResolvePatientLink::class,
            'api-client' => ResolveApiClient::class,
            'idempotent' => EnforceIdempotency::class,
            'platform' => EnsurePlatformStaff::class,
            'own-password' => RequireOwnPassword::class,
            'unlocked' => EnsureScreenUnlocked::class,
            'feature' => EnsureFeature::class,
            'people' => UseClinicPeopleWord::class,
            'portal' => ResolvePortalClinic::class,
        ]);

        // A client who isn't signed in goes to the portal's own sign-in, never the staff one.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.login') : route('login'));
        // signed in already: the portal's sign-in goes to the portal's home, the staff one to the dashboard (Laravel's default)
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.home') : (Route::has('dashboard') ? route('dashboard') : '/'));

        // The clinic (or, in the platform console, the platform connection) must be known before
        // route-model binding and permission checks run.
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolveOrganization::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, EnsurePlatformStaff::class);
        $middleware->appendToPriorityList(AuthenticatesRequests::class, ResolvePortalClinic::class);
        // the clinic's word for its people (its addresses): known once the clinic is
        $middleware->appendToPriorityList(ResolveOrganization::class, UseClinicPeopleWord::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveApiClient::class);

        $middleware->api(prepend: [AssignRequestId::class]);

        // each host serves only its own pages (SiteHost, ClientHost): before routing, which knows only its own host's
        $middleware->prepend(KeepHostsApart::class);

        $middleware->web(append: [
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            // Pages hold patient data: never keep them in the browser or a proxy cache (back button included).
            'cache.headers:no_store;private',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // an old calendar's feed link opens its clients' sessions: never kept in the session for a form's retry
        $exceptions->dontFlash(['link']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // A rule saying no to Pulse is an answer, not a fault: not logged as an error.
        $exceptions->dontReport([ToolDenied::class]);
        // Every API error in one shape (ApiError); a response a handler already built goes out as it is.
        $exceptions->render(fn (Throwable $error, Request $request) => $request->is('api/*') && ! $error instanceof HttpResponseException
            ? ApiError::response($error, $request)
            : null);
        // The database said no (a rule the code didn't check first): its sentence as an error toast, never a 500.
        $exceptions->render(fn (QueryException $error, Request $request) => ($refusal = DatabaseRefusal::from($error)) !== null
            ? back()->with('error', $refusal->message)
            : null);
        // Screens: 404, 403, 419, 429, 500 and 503 as a page in Vistora's own style, never the framework's.
        $exceptions->respond(fn (Response $response, Throwable $error, Request $request) => ErrorPage::response($response, $request));
    })->create();
