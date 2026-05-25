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

        $this->redirectIntended(route('dashboard'), navigate: true);
    }
}; ?>

<div>
    <flux:heading size="lg">{{ __('Welcome back') }}</flux:heading>
    <flux:text class="mt-1">{{ __('Sign in to your Heartbeat account.') }}</flux:text>

    <form wire:submit="login" class="mt-6 space-y-5">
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

    <flux:text class="mt-6 text-center text-sm">
        {{ __("Don't have an account?") }}
        <flux:link :href="route('register')" wire:navigate>{{ __('Create one') }}</flux:link>
    </flux:text>
</div>
