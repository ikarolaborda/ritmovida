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

        return [
            'user' => $user,
            'latestReading' => $latestReading,
            'bodyFat' => $latestReading?->bodyComposition?->body_fat_pct,
            'todaysKcal' => $todaysKcal,
            'activeGoals' => $user->goals()
                ->where('status', GoalStatusEnum::Active->value)
                ->count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">Hi, {{ $user->name }}</flux:heading>
        <flux:text>Today's snapshot of your health.</flux:text>
    </header>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <flux:card>
            <flux:subheading>Weight</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $latestReading ? $latestReading->weightInKg() . ' kg' : '— kg' }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ $latestReading ? 'Last measured ' . $latestReading->measured_at->diffForHumans() : 'No reading yet' }}
            </flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>Body fat</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $bodyFat ? $bodyFat . ' %' : '— %' }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $bodyFat ? 'From your latest reading' : 'Pair the scale to start' }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>Today's kcal</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($todaysKcal) }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $todaysKcal > 0 ? 'Logged today' : 'Log a meal to fill this in' }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>Active goals</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $activeGoals }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $activeGoals > 0 ? 'In progress' : 'Define one in Goals' }}</flux:text>
        </flux:card>
    </div>

    <flux:card>
        <flux:heading>Get started</flux:heading>
        <flux:text class="mt-1">A few quick steps to make Heartbeat useful.</flux:text>
        <ul class="mt-4 space-y-2 text-sm">
            <li class="flex items-start gap-2"><flux:icon.scale class="size-4 text-rose-500" />Pair your Xiaomi Mi Body Composition Scale 2 in <flux:link :href="route('measurements.index')" wire:navigate>Measurements</flux:link>.</li>
            <li class="flex items-start gap-2"><flux:icon.flag class="size-4 text-rose-500" />Define a goal in <flux:link :href="route('goals.index')" wire:navigate>Goals</flux:link>.</li>
            <li class="flex items-start gap-2"><flux:icon.sparkles class="size-4 text-rose-500" />Chat with the <flux:link :href="route('coach')" wire:navigate>Health Coach</flux:link> for personalized recommendations.</li>
        </ul>
    </flux:card>
</div>
