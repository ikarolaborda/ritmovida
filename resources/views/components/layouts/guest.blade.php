<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ request()->routeIs('register') ? __('Create account') : __('Sign in') }} · Ritmovida</title>
        @include('partials.favicons')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>
    <body class="rv-guest antialiased">
        <main class="rv-access">
            <div class="rv-poster">
                <img src="{{ asset('morning-run.webp') }}" alt="" width="1122" height="1402" fetchpriority="high">
                <div class="rv-wordmark"><x-app-logo class="size-8" /> Ritmovida</div>
                <p>{{ __('Your daily health companion.') }}</p>
            </div>
            <section class="rv-account">
                <div class="flex flex-wrap items-center justify-between gap-2 md:justify-end">
                    <div class="rv-wordmark md:hidden!"><x-app-logo class="size-6" /> Ritmovida</div>
                    <form method="GET" class="rv-language">
                        <flux:icon.globe-alt class="size-4" />
                        <select name="lang" data-testid="guest-locale" aria-label="{{ __('Language') }}" onchange="this.form.requestSubmit()">
                            @foreach (config('heartbeat.locales') as $code => $label)
                                <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit">{{ __('Save') }}</button></noscript>
                    </form>
                </div>
                <div class="my-auto w-full max-w-sm self-center">
                    @if (session('status'))
                        <flux:callout variant="success" class="mb-4">{{ session('status') }}</flux:callout>
                    @endif
                    <noscript>{{ __('Enable JavaScript to sign in or create an account.') }}</noscript>
                    {{ $slot }}
                </div>
            </section>
        </main>
        @fluxScripts
    </body>
</html>
