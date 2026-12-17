<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new
#[Layout('components.layouts.guest')]
class extends Component
{
    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|email|max:255|unique:users,email')]
    public string $email = '';

    #[Validate('required|string|min:8|confirmed')]
    public string $password = '';

    #[Validate('required|string|min:8')]
    public string $password_confirmation = '';

    public function register(): void
    {
        $data = $this->validate();

        $user = new User([
            'name' => $data['name'],
            'locale' => session('guest_locale'),
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $user->password_set_at = now();
        $user->save();

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('dashboard'));
    }
}; ?>

<div wire:cloak>
    <flux:heading size="xl" level="1">{{ __('Create your account') }}</flux:heading>
    <flux:text class="mt-1">{{ __('Start tracking your health in seconds.') }}</flux:text>

    <form wire:submit="register" method="post" class="mt-6 space-y-5">
        <flux:input wire:model="name" :label="__('Name')" required autofocus autocomplete="name" />
        <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />
        <flux:input wire:model="password" :label="__('Password')" type="password" required autocomplete="new-password" viewable />
        <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" />

        <flux:button variant="primary" type="submit" class="w-full">
            {{ __('Create account') }}
        </flux:button>
    </form>

    <flux:text class="mt-6 text-center text-sm">
        {{ __('Already have an account?') }}
        <flux:link :href="route('login')" wire:navigate>{{ __('Sign in') }}</flux:link>
    </flux:text>
</div>
