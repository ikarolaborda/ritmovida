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
            ->where('weight_g', '>', 0)
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

        $todaysKcal = $user->meals()
            ->whereDate('logged_at', today())
            ->with('items.food')
            ->get()
            ->sum(fn ($meal): int => $meal->totalCalories());

        $profile = $user->profile;

        $weightSeries = ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('weight_g', '>', 0)
            ->orderByDesc('measured_at')
            ->limit(30)
            ->get(['measured_at', 'weight_g'])
            ->reverse()
            ->map(fn (ScaleReading $reading): array => [
                't' => $reading->measured_at->format('M j'),
                'kg' => round($reading->weight_g / 1000, 2),
            ])
            ->values()
            ->all();

        // Reference snapshots: the most recent weight at or before each cutoff,
        // for at-a-glance comparison. Null when no reading existed that far back.
        $weightReferences = collect([7, 30, 60])->map(function (int $days) use ($user): array {
            $cutoff = now()->subDays($days)->startOfDay();

            $reading = ScaleReading::query()
                ->where('user_id', $user->id)
                ->where('weight_g', '>', 0)
                ->where('measured_at', '<=', $cutoff)
                ->orderByDesc('measured_at')
                ->first();

            return [
                'days' => $days,
                'kg' => $reading !== null ? round($reading->weight_g / 1000, 2) : null,
                'on' => $reading?->measured_at?->format('M j'),
            ];
        })->all();

        return [
            'user' => $user,
            'weightReferences' => $weightReferences,
            'latestReading' => $latestReading,
            'bodyFat' => $latestReading?->bodyComposition?->body_fat_pct,
            'bodyScore' => $latestReading?->bodyComposition?->body_score,
            'weightSeries' => $weightSeries,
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
            <flux:subheading>{{ __('Body score') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $bodyScore !== null ? $bodyScore . ' / 100' : '—' }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $bodyScore !== null ? __('From your latest reading') : __('Pair the scale to start') }}</flux:text>
        </flux:card>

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
        <flux:heading size="sm">{{ __('Weight for reference') }}</flux:heading>
        <div class="mt-3 grid grid-cols-3 gap-4">
            @foreach ($weightReferences as $ref)
                <div>
                    <flux:subheading>{{ __(':n days ago', ['n' => $ref['days']]) }}</flux:subheading>
                    <flux:heading size="lg" class="mt-1">{{ $ref['kg'] !== null ? $ref['kg'] . ' kg' : '—' }}</flux:heading>
                    @if ($ref['on'])
                        <flux:text class="text-xs text-zinc-400">{{ $ref['on'] }}</flux:text>
                    @endif
                </div>
            @endforeach
        </div>
    </flux:card>

    @if (count($weightSeries) >= 2)
        <flux:card>
            <flux:heading>{{ __('Weight trend') }}</flux:heading>
            <div class="mt-4 h-64">
                <canvas id="weight-trend" wire:ignore></canvas>
            </div>
        </flux:card>

        @script
        <script>
            const canvas = document.getElementById('weight-trend');
            const series = @js($weightSeries);

            if (canvas && window.Chart && series.length) {
                new window.Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: series.map(point => point.t),
                        datasets: [{
                            data: series.map(point => point.kg),
                            borderColor: '#f43f5e',
                            backgroundColor: 'rgba(244, 63, 94, 0.12)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                            borderWidth: 2,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { ticks: { callback: (value) => Number(value).toFixed(2) + ' kg' } },
                        },
                    },
                });
            }
        </script>
        @endscript
    @endif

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
