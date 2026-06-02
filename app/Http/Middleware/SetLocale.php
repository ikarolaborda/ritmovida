<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the authenticated user's chosen locale for the request. Only ever sets a locale that is in
 * the configured allowlist, so a guest, the API (which localizes via Accept-Language), or a stale
 * unsupported value all fall through to the global APP_LOCALE — the per-user choice can never break
 * localization or honor arbitrary input.
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (is_string($locale) && array_key_exists($locale, (array) config('heartbeat.locales'))) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
