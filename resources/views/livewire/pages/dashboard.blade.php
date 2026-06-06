<?php

use App\Actions\Health\GenerateEnergyBalanceInsight;
use App\Enums\AiFeatureEnum;
use App\Enums\GoalStatusEnum;
use App\Models\ScaleReading;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Health\EnergyBalanceService;
use Livewire\Volt\Component;

new class extends Component
{
    public ?string $energyInsight = null;

    public ?string $insightNotice = null;

    /**
     * On-demand coach interpretation of today's deterministic energy balance.
     * The numbers are always computed server-side; the AI only ever explains them,
     * and every degraded path (no profile, no API key, quota reached, provider
     * error) leaves the figures intact and shows a quiet notice instead.
     */
    public function generateInsight(
        EnergyBalanceService $energyBalance,
        EnsureAiQuota $quota,
        GenerateEnergyBalanceInsight $insight,
    ): void {
        $this->energyInsight = null;
        $this->insightNotice = null;

        $user = auth()->user();
        $balance = $energyBalance->forUser($user);

        if (! $balance->balanceAvailable()) {
            $this->insightNotice = __('Complete your profile to unlock the coach insight.');

            return;
        }

        $provider = (string) config('heartbeat.coach.provider', 'openai');

        if (blank(config('prism.providers.'.$provider.'.api_key'))) {
            $this->insightNotice = __('AI coaching is not configured.');

            return;
        }

        $decision = $quota->evaluate($user, AiFeatureEnum::EnergyInsight);

        if ($decision->shouldBlock()) {
            $this->insightNotice = __('You have reached your AI usage limit for this month.');

            return;
        }

        $text = $insight->execute($user, $balance);

        if ($text === null) {
            $this->insightNotice = __("The coach insight couldn't be generated right now.");

            return;
        }

        $quota->recordInput($user, AiFeatureEnum::EnergyInsight, 'energy-insight:'.now()->toDateString());
        $this->energyInsight = $text;
    }

    public function with(): array
    {
        $user = auth()->user();

        $energy = app(EnergyBalanceService::class)->forUser($user);

        $latestReading = ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('weight_g', '>', 0)
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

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
            'energy' => $energy,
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
            <flux:subheading>{{ __('Active goals') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $activeGoals }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $activeGoals > 0 ? __('In progress') : __('Define one in Goals') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __("Today's kcal") }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($energy->foodKcal) }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $energy->foodKcal > 0 ? __('Eaten today') : __('Log a meal to fill this in') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __('Exercise') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($energy->exerciseKcal) }} {{ __('kcal') }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $energy->exerciseKcal > 0 ? __('Burned in workouts') : __('Log a workout to fill this in') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __('Movement') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($energy->movementKcal) }} {{ __('kcal') }}</flux:heading>
            <flux:text class="mt-1 text-sm text-zinc-500">{{ $energy->movementKcal > 0 ? __('Active energy outside workouts') : __('Sync your watch to fill this in') }}</flux:text>
        </flux:card>

        <flux:card>
            <flux:subheading>{{ __('Energy balance') }}</flux:subheading>
            @if ($energy->balanceAvailable())
                <flux:heading size="lg" class="mt-1 {{ $energy->isDeficit() ? 'text-emerald-600' : 'text-amber-600' }}">
                    {{ ($energy->balanceKcal > 0 ? '+' : '') . number_format($energy->balanceKcal) }} {{ __('kcal') }}
                </flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-500">{{ $energy->isDeficit() ? __('Calorie deficit today') : __('Calorie surplus today') }}</flux:text>
            @else
                <flux:heading size="lg" class="mt-1">—</flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-500">{{ __('Add a scale reading to compute this') }}</flux:text>
            @endif
        </flux:card>
    </div>

    <flux:card>
        <flux:heading size="sm">{{ __('Calorie deficit') }}</flux:heading>
        @if ($energy->balanceAvailable())
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ __('Eaten') }} {{ number_format($energy->foodKcal) }} {{ __('kcal') }}
                &middot; {{ __('Burned') }} {{ number_format($energy->bmrKcal + $energy->activeKcal()) }} {{ __('kcal') }}
                ({{ __('BMR') }} {{ number_format($energy->bmrKcal) }} + {{ __('exercise') }} {{ number_format($energy->exerciseKcal) }} + {{ __('movement') }} {{ number_format($energy->movementKcal) }})
            </flux:text>

            <div class="mt-4 flex items-center gap-3">
                <flux:button size="sm" variant="primary" icon="sparkles" wire:click="generateInsight" wire:loading.attr="disabled" wire:target="generateInsight">
                    {{ __('Get coach insight') }}
                </flux:button>
                <flux:text wire:loading wire:target="generateInsight" class="text-sm text-zinc-500">{{ __('Thinking…') }}</flux:text>
            </div>

            @if ($energyInsight)
                <flux:callout class="mt-4" icon="sparkles">
                    <flux:callout.text>{{ $energyInsight }}</flux:callout.text>
                </flux:callout>
            @elseif ($insightNotice)
                <flux:text class="mt-3 text-sm text-zinc-500">{{ $insightNotice }}</flux:text>
            @endif
        @else
            <flux:text class="mt-1 text-sm text-zinc-500">{{ __('Your calorie deficit compares what you eat against your resting burn plus exercise and movement. Add your profile and a scale reading to unlock it.') }}</flux:text>
        @endif
    </flux:card>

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
