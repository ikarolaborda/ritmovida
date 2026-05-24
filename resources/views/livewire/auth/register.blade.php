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

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('dashboard'), navigate: true);
    }
}; ?>

<div>
    <flux:heading size="lg">Create your account</flux:heading>
    <flux:text class="mt-1">Start tracking your health in seconds.</flux:text>

    <form wire:submit="register" class="mt-6 space-y-5">
        <flux:input wire:model="name" label="Name" required autofocus autocomplete="name" />
        <flux:input wire:model="email" label="Email" type="email" required autocomplete="email" />
        <flux:input wire:model="password" label="Password" type="password" required autocomplete="new-password" viewable />
        <flux:input wire:model="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />

        <flux:button variant="primary" type="submit" class="w-full">
            Create account
        </flux:button>
    </form>

    <flux:text class="mt-6 text-center text-sm">
        Already have an account?
        <flux:link :href="route('login')" wire:navigate>Sign in</flux:link>
    </flux:text>
</div>
