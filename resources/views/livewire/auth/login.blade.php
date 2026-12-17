<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new
#[Layout('components.layouts.guest')]
class extends Component
{
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate();

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        session()->regenerate();

        $this->redirectIntended(route('dashboard'));
    }
}; ?>

<div wire:cloak>
    <flux:heading size="xl" level="1">{{ __('Welcome back') }}</flux:heading>
    <flux:text class="mt-1">{{ __('Sign in to your Ritmovida account.') }}</flux:text>

    <form wire:submit="login" method="post" class="mt-6 space-y-5">
        <flux:input
            wire:model="email"
            :label="__('Email')"
            type="email"
            autocomplete="email"
            required
            autofocus
        />

        <flux:input
            wire:model="password"
            :label="__('Password')"
            type="password"
            autocomplete="current-password"
            required
            viewable
        />

        <flux:checkbox wire:model="remember" :label="__('Remember me')" />

        <flux:button variant="primary" type="submit" class="w-full">
            {{ __('Sign in') }}
        </flux:button>
    </form>

    @if (config('services.apple.web_client_id'))
        <div class="mt-4 flex items-center gap-3">
            <flux:separator class="flex-1" />
            <flux:text class="text-xs">{{ __('or') }}</flux:text>
            <flux:separator class="flex-1" />
        </div>

        {{-- Full-page navigation (not wire:navigate): this leaves the app for Apple's authorize page.
             The Apple logo is inlined (Heroicons/Lucide carry no brand glyph) with currentColor so it
             tracks the button's foreground in light/dark. --}}
        <flux:button :href="route('auth.apple.redirect')" class="mt-4 w-full">
            <span class="inline-flex items-center justify-center gap-2">
                <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.74-1.517.03-2.01-.89-3.71-.89-1.7 0-2.24.86-3.69.92-1.42.05-2.5-1.45-3.46-2.78-1.96-2.85-3.46-8.06-1.45-11.57.99-1.75 2.76-2.86 4.68-2.89 1.45-.03 2.83.98 3.72.98.89 0 2.57-1.21 4.33-1.03.74.03 2.81.3 4.14 2.26-.11.07-2.47 1.44-2.45 4.29.03 3.4 2.98 4.53 3.01 4.54z" />
                </svg>
                {{ __('Sign in with Apple') }}
            </span>
        </flux:button>
    @endif

    <flux:text class="mt-6 text-center text-sm">
        {{ __("Don't have an account?") }}
        <flux:link :href="route('register')" wire:navigate>{{ __('Create one') }}</flux:link>
    </flux:text>
</div>
