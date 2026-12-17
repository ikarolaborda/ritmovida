<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Traits\Localizable;
use Symfony\Component\HttpFoundation\Response;

final class SetApiLocale
{
    use Localizable;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locales = config('heartbeat.locales');
        $saved = $request->user()?->locale;
        $fallback = is_string($saved) && isset($locales[$saved]) ? $saved : config('app.locale');

        // Symfony uses the first choice when no acceptable language matches.
        $locale = $request->getPreferredLanguage([$fallback, ...array_keys($locales)]);

        return $this->withLocale($locale, fn (): Response => $next($request));
    }
}
