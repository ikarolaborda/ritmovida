<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = config('heartbeat.locales');
        $language = $request->query('lang');

        if ($request->isMethod('GET') && $request->routeIs('login', 'register')
            && ! $request->user() && is_string($language) && isset($locales[$language])) {
            $request->session()->put('guest_locale', $language);
        }

        $locale = $request->user()?->locale ?? $request->session()->get('guest_locale');

        if (is_string($locale) && isset($locales[$locale])) {
            App::setLocale($locale);
        }

        return $next($request);
    }
}
