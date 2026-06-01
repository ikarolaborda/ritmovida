<?php

use App\Http\Middleware\EnsureActiveSubscription;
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
