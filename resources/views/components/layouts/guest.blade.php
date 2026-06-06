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
    </head>
    <body class="min-h-full bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="flex min-h-screen items-center justify-center px-4 py-12">
            <div class="w-full max-w-md space-y-8">
                <div class="flex flex-col items-center gap-3">
                    <div class="flex size-12 items-center justify-center rounded-full bg-rose-500/10">
                        <x-app-logo class="size-7" />
                    </div>
                    <flux:heading size="xl">{{ config('app.name', 'Ritmovida') }}</flux:heading>
                    <flux:text class="text-center text-zinc-500">{{ __('Your daily health companion.') }}</flux:text>
                </div>

                @if (session('status'))
                    <flux:callout variant="success">{{ session('status') }}</flux:callout>
                @endif

                <flux:card>
                    {{ $slot }}
                </flux:card>
            </div>
        </div>

        @fluxScripts
    </body>
</html>
