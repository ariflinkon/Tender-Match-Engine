<?php

use App\Http\Middleware\AdminAccess;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NotSuspended;
use App\Http\Middleware\RequireCompany;
use App\Http\Middleware\RequireCompanyRole;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        using: fn () => Route::middleware('web')->prefix(config('tender.base_path'))->group(base_path('routes/web.php')),
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance']);
        $middleware->web(append: [
            SecurityHeaders::class,
            NotSuspended::class,
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->alias(['company' => RequireCompany::class, 'role' => RequireCompanyRole::class, 'admin' => AdminAccess::class]);
        // The company must be known before route models load, because their queries depend on it.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureEmailIsVerified::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireCompany::class);
        $middleware->validateCsrfTokens(except: ['*ipn/eps', '*telegram/webhook']);
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->routeIs('admin.*') ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (): string => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            if ($status === 419) {
                return back()->with('error', __('app.page_expired'));
            }
            if ($request->expectsJson() || (config('app.debug') && $status === 500) || ! in_array($status, [403, 404, 429, 500, 503], true)) {
                return $response;
            }

            return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
