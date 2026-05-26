<?php

use App\Enums\GoalStatusEnum;
use App\Models\ScaleReading;
use Livewire\Volt\Component;

new class extends Component
{
    public function with(): array
    {
        $user = auth()->user();

        $latestReading = ScaleReading::query()
            ->where('user_id', $user->id)
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

        $todaysKcal = $user->meals()
            ->whereDate('logged_at', today())
            ->with('items.food')
            ->get()
            ->sum(fn ($meal): int => $meal->totalCalories());

        $profile = $user->profile;

        return [
            'user' => $user,
            'latestReading' => $latestReading,
            'bodyFat' => $latestReading?->bodyComposition?->body_fat_pct,
            'todaysKcal' => $todaysKcal,
            'activeGoals' => $user->goals()
                ->where('status', GoalStatusEnum::Active->value)
                ->count(),
            'profileIncomplete' => $profile === null
                || $profile->height_cm === null
                || $profile->dob === null
                || $profile->sex === null,
        ];
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Hi, :name', ['name' => $user->name]) }}</flux:heading>
        <flux:text>{{ __("Today's snapshot of your health.") }}</flux:text>
    </header>

    @if ($profileIncomplete)
        <flux:callout variant="warning" icon="user">
            <flux:callout.heading>{{ __('Complete your profile to unlock body metrics') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Body fat, muscle, water, and BMI need your height, date of birth, and sex. Without them the scale can only record weight.') }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('profile.edit')" wire:navigate size="sm">{{ __('Complete profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card>
            <flux:subheading>{{ __('Weight') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $latestReading ? $latestReading->weightInKg() . ' kg' : '— kg' }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ $latestReading ? __('Last measured :time', ['time' => $latestReading->measured_at->diffForHumans()]) : __('No reading yet') }}
            </flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __('Body fat') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $bodyFat ? $bodyFat . ' %' : '— %' }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $bodyFat ? __('From your latest reading') : __('Pair the scale to start') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __("Today's kcal") }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($todaysKcal) }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $todaysKcal > 0 ? __('Logged today') : __('Log a meal to fill this in') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __('Active goals') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $activeGoals }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $activeGoals > 0 ? __('In progress') : __('Define one in Goals') }}</flux:text>
        </flux:card>
    </div>

    <flux:card>
        <flux:heading>{{ __('Get started') }}</flux:heading>
        <flux:text class="mt-1">{{ __('A few quick steps to make Heartbeat useful.') }}</flux:text>
        <ul class="mt-4 space-y-2 text-sm">
            <li class="flex items-start gap-2"><flux:icon.scale class="size-4 text-rose-500" />{{ __('Pair your Xiaomi Mi Body Composition Scale 2 in') }} <flux:link :href="route('measurements.index')" wire:navigate>{{ __('Measurements') }}</flux:link>.</li>
            <li class="flex items-start gap-2"><flux:icon.flag class="size-4 text-rose-500" />{{ __('Define a goal in') }} <flux:link :href="route('goals.index')" wire:navigate>{{ __('Goals') }}</flux:link>.</li>
            <li class="flex items-start gap-2"><flux:icon.sparkles class="size-4 text-rose-500" />{{ __('Chat with the') }} <flux:link :href="route('coach')" wire:navigate>{{ __('Health Coach') }}</flux:link> {{ __('for personalized recommendations.') }}</li>
        </ul>
    </flux:card>
</div>
