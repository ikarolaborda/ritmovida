<?php

use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a TLS-terminating proxy (Azure Container Apps ingress, Cloudflare, etc.) trust the
        // forwarded headers so the app sees the real client IP and https scheme — otherwise generated
        // URLs, redirects, and secure cookies break.
        $middleware->trustProxies(at: '*');

        // Applies the authenticated user's chosen locale per request. Appended to the web group so it
        // runs after the session starts and the user resolves; falls through to APP_LOCALE otherwise.
        $middleware->web(append: [
            SetLocale::class,
        ]);

        $middleware->api(append: [
            SetApiLocale::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'subscribed' => EnsureActiveSubscription::class,
        ]);

        // Apple posts the Sign in with Apple callback cross-site, so it can't carry our CSRF token;
        // the single-use session `state` parameter is the CSRF control for that route instead.
        $middleware->validateCsrfTokens(except: [
            'auth/apple/callback',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
