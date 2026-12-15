<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name', 'Ritmovida') }}</title>

        @include('partials.favicons')

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
        @if (filled(config('cashier.client_side_token')) || filled(config('cashier.seller_id')))
            @paddleJS
        @endif
    </head>
    <body class="min-h-full bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <flux:sidebar sticky collapsible="mobile" class="border-r border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" inset="left" />

            <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2 px-2 py-3">
                <x-app-logo class="size-7" />
                <span class="text-lg font-semibold tracking-tight">Ritmovida</span>
            </a>

            <flux:navlist variant="outline">
                <flux:navlist.item :href="route('dashboard')" icon="home" wire:navigate :current="request()->routeIs('dashboard')">{{ __('Dashboard') }}</flux:navlist.item>
                <flux:navlist.item :href="route('measurements.index')" icon="scale" wire:navigate :current="request()->routeIs('measurements.*')">{{ __('Measurements') }}</flux:navlist.item>
                <flux:navlist.item :href="route('meals.index')" icon="cake" wire:navigate :current="request()->routeIs('meals.*')">{{ __('Meals') }}</flux:navlist.item>
                <flux:navlist.item :href="route('medications.index')" icon="beaker" wire:navigate :current="request()->routeIs('medications.*')">{{ __('Medications') }}</flux:navlist.item>
                <flux:navlist.item :href="route('prescriptions.index')" icon="document-text" wire:navigate :current="request()->routeIs('prescriptions.*')">{{ __('Prescriptions') }}</flux:navlist.item>
                <flux:navlist.item :href="route('workouts.index')" icon="bolt" wire:navigate :current="request()->routeIs('workouts.*')">{{ __('Workouts') }}</flux:navlist.item>
                <flux:navlist.item :href="route('goals.index')" icon="flag" wire:navigate :current="request()->routeIs('goals.*')">{{ __('Goals') }}</flux:navlist.item>
                <flux:navlist.item :href="route('history.index')" icon="clock" wire:navigate :current="request()->routeIs('history.*')">{{ __('History') }}</flux:navlist.item>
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

        <flux:header container class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            <flux:spacer />
            <flux:brand href="{{ route('dashboard') }}" name="Ritmovida" wire:navigate />
        </flux:header>

        <flux:main container>
            @if (session('status'))
                <flux:callout variant="success" class="mb-4">{{ session('status') }}</flux:callout>
            @endif

            {{ $slot }}
        </flux:main>

        @fluxScripts
    </body>
</html>
