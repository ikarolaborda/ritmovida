<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            $pageTitle = match (request()->route()?->getName()) {
                'measurements.index', 'measurements.show' => __('Measurements'),
                'goals.index' => __('Goals'),
                'history.index' => __('History'),
                'meals.index' => __('Meals'),
                'workouts.index' => __('Workouts'),
                'medications.index' => __('Medications'),
                'prescriptions.index' => __('Prescriptions'),
                'therapy.index' => __('Sessions'),
                'coach' => __('Health Coach'),
                'profile.edit' => __('Profile'),
                'plan' => __('Plan'),
                default => __('Dashboard'),
            };
        @endphp
        <title>{{ $title ?? $pageTitle }} · Ritmovida</title>

        @include('partials.favicons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
        @if (filled(config('cashier.client_side_token')) || filled(config('cashier.seller_id')))
            @paddleJS
        @endif
    </head>
    <body class="rv-shell min-h-full antialiased">
        <a href="#content" class="rv-skip">{{ __('Skip to content') }}</a>
        <flux:sidebar sticky collapsible="mobile" class="rv-sidebar">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" inset="left" />
            <a href="{{ route('dashboard') }}" wire:navigate class="rv-wordmark mb-2 px-3 py-2">
                <x-app-logo class="size-8" /> Ritmovida
            </a>

            <div class="hidden px-1 lg:block"><x-quick-add /></div>

            <flux:navlist>
                <flux:navlist.item :href="route('dashboard')" icon="home" wire:navigate :current="request()->routeIs('dashboard')">{{ __('Dashboard') }}</flux:navlist.item>
                <flux:navlist.item :href="route('measurements.index')" icon="chart-bar" wire:navigate :current="request()->routeIs('measurements.*')">{{ __('Measurements') }}</flux:navlist.item>
                <flux:navlist.item :href="route('goals.index')" icon="flag" wire:navigate :current="request()->routeIs('goals.*')">{{ __('Goals') }}</flux:navlist.item>
                <flux:navlist.item :href="route('history.index')" icon="clock" wire:navigate :current="request()->routeIs('history.*')">{{ __('History') }}</flux:navlist.item>
                <div class="rv-nav-label">{{ __('Daily log') }}</div>
                <flux:navlist.item :href="route('meals.index')" icon="cake" wire:navigate :current="request()->routeIs('meals.*')">{{ __('Meals') }}</flux:navlist.item>
                <flux:navlist.item :href="route('workouts.index')" icon="bolt" wire:navigate :current="request()->routeIs('workouts.*')">{{ __('Workouts') }}</flux:navlist.item>
                <flux:navlist.item :href="route('medications.index')" icon="beaker" wire:navigate :current="request()->routeIs('medications.*')">{{ __('Medications') }}</flux:navlist.item>
                <div class="rv-nav-label">{{ __('Care') }}</div>
                <flux:navlist.item :href="route('prescriptions.index')" icon="document-text" wire:navigate :current="request()->routeIs('prescriptions.*')">{{ __('Prescriptions') }}</flux:navlist.item>
                <flux:navlist.item :href="route('therapy.index')" icon="chat-bubble-left-right" wire:navigate :current="request()->routeIs('therapy.*')">{{ __('Sessions') }}</flux:navlist.item>
                <flux:navlist.item :href="route('coach')" icon="sparkles" wire:navigate :current="request()->routeIs('coach')">{{ __('Coach') }}</flux:navlist.item>
            </flux:navlist>

            <flux:spacer />

            @auth
                <flux:dropdown position="top" align="start">
                    <flux:profile :name="auth()->user()->name" :initials="\Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')" />
                    <flux:menu>
                        <flux:menu.item :href="route('profile.edit')" icon="user-circle" wire:navigate>{{ __('Profile') }}</flux:menu.item>
                        <flux:menu.item :href="route('plan')" icon="credit-card" wire:navigate>{{ __('Plan') }}</flux:menu.item>
                        <flux:menu.separator />
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" variant="danger">{{ __('Sign out') }}</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            @endauth
        </flux:sidebar>

        <flux:header class="items-center justify-between lg:hidden">
            <div class="size-10">
                <flux:sidebar.toggle x-cloak icon="bars-2" inset="left" />
            </div>
            <a class="rv-wordmark" href="{{ route('dashboard') }}" wire:navigate><x-app-logo class="size-6" /> Ritmovida</a>
            <a href="{{ route('coach') }}" wire:navigate aria-label="{{ __('Coach') }}" class="p-2"><flux:icon.sparkles class="size-5" /></a>
        </flux:header>

        <flux:main container id="content" role="main" tabindex="-1">
            @if (session('status'))
                <flux:callout variant="success" class="mb-4">{{ session('status') }}</flux:callout>
            @endif

            {{ $slot }}
        </flux:main>

        <nav class="rv-dock lg:hidden!" data-testid="mobile-nav" aria-label="{{ __('Quick navigation') }}">
            <div>
                @foreach ([
                    ['dashboard', 'home', __('Home')],
                    ['measurements.index', 'chart-bar', __('Progress')],
                    ['goals.index', 'flag', __('Goals')],
                    ['profile.edit', 'user', __('Profile')],
                ] as [$route, $icon, $label])
                    <a href="{{ route($route) }}" wire:navigate @if (request()->routeIs($route) || ($route === 'measurements.index' && request()->routeIs('measurements.show'))) aria-current="page" @endif>
                        <flux:icon :name="$icon" class="size-5" />
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
            <x-quick-add mobile />
        </nav>

        @fluxScripts
    </body>
</html>
