<?php

use App\Actions\Health\GenerateEnergyBalanceInsight;
use App\Enums\AiFeatureEnum;
use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Enums\VitalKindEnum;
use App\Models\ScaleReading;
use App\Models\VitalReading;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Health\DeficitProjectionService;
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
        DeficitProjectionService $projectionService,
        EnsureAiQuota $quota,
        GenerateEnergyBalanceInsight $insight,
    ): void {
        $this->energyInsight = null;
        $this->insightNotice = null;

        $user = auth()->user();
        $history = $energyBalance->historyForUser($user);
        $balance = $history->today()->balance;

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

        $text = $insight->execute($user, $balance, $projectionService->forUser($user, $history));

        if ($text === null) {
            $this->insightNotice = __("The coach insight couldn't be generated right now.");

            return;
        }

        $quota->recordInput($user, AiFeatureEnum::EnergyInsight, 'energy-insight:'.now()->toDateString());
        $this->energyInsight = $text;
    }

    private function latestVital($user, VitalKindEnum $kind): ?VitalReading
    {
        return VitalReading::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind->value)
            ->orderByDesc('measured_at')
            ->first();
    }

    public function with(): array
    {
        $user = auth()->user();

        $energyHistory = app(EnergyBalanceService::class)->historyForUser($user);
        $projection = app(DeficitProjectionService::class)->forUser($user, $energyHistory);
        $energy = $energyHistory->today()->balance;

        $deficitSeries = array_map(fn ($day): array => [
            't' => \Illuminate\Support\Carbon::parse($day->date)->isoFormat('D MMM'),
            'kcal' => $day->balance->balanceKcal,
        ], $energyHistory->days);

        $readings = ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('weight_g', '>', 0)
            ->orderByDesc('measured_at')
            ->orderByDesc('id');

        $latestReading = (clone $readings)->with('bodyComposition')->first();
        $profile = $user->profile;

        // Keep the last reading of each day for the chart. Compare with the
        // last known weight before each cutoff, even on days with no readings.
        $cutoffs = collect([3, 7, 14, 30, 60, 90])
            ->mapWithKeys(fn (int $days): array => [$days => today()->subDays($days)]);
        $references = [];
        $daily = [];
        $first = null;

        foreach ($readings->select('measured_at', 'weight_g')->cursor() as $reading) {
            $date = $reading->measured_at;
            $point = ['t' => $date->toDateString(), 'kg' => $reading->weightInKg()];
            $daily[$point['t']] ??= $point;
            $first = $point;

            foreach ($cutoffs as $days => $cutoff) {
                if (! isset($references[$days]) && $date <= $cutoff) {
                    $references[$days] = $point;
                }
            }
        }

        $references[0] = $first;
        $activeGoals = $user->goals()->where('status', GoalStatusEnum::Active->value)->latest()->get(['type', 'target_value']);
        $target = $activeGoals->firstWhere('type', GoalTypeEnum::Weight)?->target_value;

        return [
            'user' => $user,
            'weightReferences' => $references,
            'weightTarget' => $target !== null ? (float) $target : ($profile?->target_weight_g ? $profile->target_weight_g / 1000 : null),
            'targetRoute' => $target === null && $profile?->target_weight_g ? 'profile.edit' : 'goals.index',
            'weightRanges' => [
                ['label' => __('90D'), 'start' => today()->subDays(89)->toDateString()],
                ['label' => __('6M'), 'start' => today()->subMonthsNoOverflow(6)->toDateString()],
                ['label' => __('1Y'), 'start' => today()->subYearNoOverflow()->toDateString()],
                ['label' => __('All'), 'start' => null],
            ],
            'latestReading' => $latestReading,
            'bodyFat' => $latestReading?->bodyComposition?->body_fat_pct,
            'bodyScore' => $latestReading?->bodyComposition?->body_score,
            'weightSeries' => array_reverse(array_values($daily)),
            'energy' => $energy,
            'projection' => $projection,
            'deficitSeries' => $deficitSeries,
            'latestRestingHr' => $this->latestVital($user, VitalKindEnum::RestingHeartRate),
            'latestBloodPressure' => $this->latestVital($user, VitalKindEnum::BloodPressure),
            'activeGoals' => $activeGoals->count(),
            'profileIncomplete' => $profile === null
                || $profile->height_cm === null
                || $profile->dob === null
                || $profile->sex === null,
        ];
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    @php
        $needsProfile = ! $energy->balanceAvailable() && $latestReading && $profileIncomplete;
        $balanceHint = match (true) {
            $needsProfile => __('Complete profile'),
            ! $energy->balanceAvailable() => __('Add a scale reading to compute this'),
            $energy->balanceKcal === 0 => __('Balanced'),
            $energy->isDeficit() => __('Calorie deficit today'),
            default => __('Calorie surplus today'),
        };
    @endphp
    <header class="flex items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ __('Hi, :name', ['name' => $user->name]) }}</flux:heading>
            <flux:text class="mt-1">{{ __("Today's snapshot of your health.") }}</flux:text>
        </div>
        <div class="hidden items-center gap-2 text-sm text-zinc-600 sm:flex dark:text-zinc-300">
            <flux:icon.calendar-days class="size-4" />
            {{ today()->isoFormat('dddd, LL') }}
        </div>
    </header>

    <div class="rv-progress-grid">
        <flux:card class="rv-progress" data-testid="weight-progress">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="rv-card-title">{{ __('Weight progress') }}</h2>
                <a href="{{ route($targetRoute, $weightTarget ? [] : ['add' => 1]) }}" wire:navigate class="rv-badge">
                    <flux:icon.flag class="size-3.5" />
                    {{ $weightTarget ? __('Goal: :weight kg', ['weight' => MetricFormatter::number($weightTarget)]) : __('Set a goal') }}
                </a>
            </div>
            <div class="mt-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <strong class="text-3xl font-semibold tracking-tight">{{ $latestReading ? MetricFormatter::number($latestReading->weightInKg()) . ' kg' : '— kg' }}</strong>
                <span class="text-sm text-(--rv-muted)">{{ $latestReading ? __('Last measured :time', ['time' => $latestReading->measured_at->diffForHumans()]) : __('No reading yet') }}</span>
            </div>
            <div class="rv-weight-chart" wire:ignore
                x-data="weightChart(@js($weightSeries), @js($weightRanges), @js(today()->toDateString()))">
                <div class="relative min-h-48 flex-1">
                    {{-- Chart.js restores the canvas's original display style when switching ranges. --}}
                    <div class="absolute inset-0" x-cloak x-show="hasPoints">
                        <canvas x-ref="plot" role="img" aria-label="{{ __('Weight trend') }}"></canvas>
                    </div>
                    <div class="rv-chart-empty" x-cloak x-show="!hasPoints">
                        <flux:icon.scale class="size-7 text-(--rv-blue)" />
                        <span>{{ $latestReading ? __('No readings in this period') : __('Start with your first weigh-in') }}</span>
                        @if ($latestReading)
                            <button type="button" class="cursor-pointer underline underline-offset-4" @click="select(3)">{{ __('Show all readings') }}</button>
                        @else
                            <flux:button size="sm" variant="primary" :href="route('measurements.index', ['add' => 1])" wire:navigate>{{ __('Connect scale') }}</flux:button>
                        @endif
                    </div>
                </div>
                <div class="rv-segments" role="group" aria-label="{{ __('Period') }}">
                    @foreach ($weightRanges as $index => $range)
                        <button type="button" @click="select({{ $index }})" :aria-pressed="selected === {{ $index }} ? 'true' : 'false'">{{ $range['label'] }}</button>
                    @endforeach
                </div>
            </div>
        </flux:card>

        <flux:card data-testid="weight-changes" class="rv-changes">
            <div class="flex items-center justify-between gap-2">
                <h2 class="rv-card-title">{{ __('Weight changes') }}</h2>
                <a href="{{ route('measurements.index') }}" wire:navigate class="rv-badge" aria-label="{{ __('Measurements') }}"><flux:icon.arrow-right class="size-4" /></a>
            </div>
            @if (count($weightSeries) < 2)
                <div class="mt-4 flex flex-1 flex-col justify-center gap-5">
                    <div class="rounded-xl bg-(--rv-soft) p-4">
                        <p class="text-sm font-medium">{{ $latestReading ? __('No data') : __('Weight for reference') }}</p>
                        <p class="mt-1 text-sm text-(--rv-muted)">{{ __('Weigh in on two different days to compare your readings here.') }}</p>
                    </div>
                    <div class="divide-y divide-(--rv-hairline)">
                        @foreach ([
                            [route('meals.index', ['add' => 1]), 'cake', __('Log a meal')],
                            [route('workouts.index', ['add' => 1]), 'bolt', __('Log a workout')],
                            [route('coach'), 'sparkles', __('Health Coach')],
                        ] as [$url, $icon, $label])
                            <a href="{{ $url }}" wire:navigate class="group flex items-center gap-3 py-3 text-sm font-medium hover:underline">
                                <span class="grid size-9 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)"><flux:icon :name="$icon" class="size-4.5" /></span>
                                {{ $label }}
                                <flux:icon.chevron-right class="ms-auto size-4 text-(--rv-muted)" />
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="rv-change-table">
                    @foreach ([3, 7, 14, 30, 60, 90, 0] as $days)
                        @php
                            $reference = $weightReferences[$days] ?? null;
                            $delta = $reference && $latestReading && $reference['t'] < $latestReading->measured_at->toDateString()
                                ? round($latestReading->weightInKg() - $reference['kg'], 2) : null;
                        @endphp
                        <div class="rv-change-row">
                            <span>{{ $days ? __(':n days', ['n' => $days]) : __('All time') }}</span>
                            @if ($delta !== null)
                                @php($end = $delta <=> 0)
                                <svg viewBox="0 0 36 22" class="w-8 text-(--rv-blue)" aria-hidden="true">
                                    <path d="M1 {{ 10 + $end * 6 }} L35 {{ 10 - $end * 6 }} V22 H1Z" fill="currentColor" opacity=".15"/>
                                    <path d="M1 {{ 10 + $end * 6 }} L35 {{ 10 - $end * 6 }}" fill="none" stroke="currentColor" stroke-width="2"/>
                                </svg>
                                <strong>{{ ($delta > 0 ? '+' : '') . MetricFormatter::number($delta) }} kg</strong>
                                <span class="flex items-center gap-1">
                                    <flux:icon :name="$delta == 0 ? 'arrow-right' : ($delta > 0 ? 'arrow-up' : 'arrow-down')" class="size-4 shrink-0 text-(--rv-blue)" />
                                    {{ $delta == 0 ? __('No change') : ($delta > 0 ? __('Gain') : __('Loss')) }}
                                </span>
                            @else
                                <span></span><strong>—</strong><span>{{ __('No data') }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </flux:card>
    </div>

    @if ($profileIncomplete)
        <a class="rv-complete" href="{{ route('profile.edit') }}" wire:navigate>
            <flux:icon.user-circle class="size-7 shrink-0 text-(--rv-blue)" />
            <div>
                <strong>{{ __('Complete your profile to unlock body metrics') }}</strong>
                <p>{{ __('Body fat, muscle, water, and BMI need your height, date of birth, and sex. Without them the scale can only record weight.') }}</p>
            </div>
            <flux:icon.chevron-right class="ms-auto size-5 shrink-0" />
        </a>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <flux:card>
            <h2 class="rv-card-title">{{ __('Daily activity') }}</h2>
            <div class="rv-stats">
                <x-daily-stat icon="cake" :label="__('Today\'s kcal')" :value="MetricFormatter::number($energy->foodKcal).' '.__('kcal')" :href="route('meals.index')" />
                <x-daily-stat icon="bolt" :label="__('Exercise')" :value="MetricFormatter::number($energy->exerciseKcal).' '.__('kcal')" :href="route('workouts.index')" />
                <x-daily-stat icon="fire" :label="__('Movement')" :value="MetricFormatter::number($energy->movementKcal).' '.__('kcal')" :hint="$energy->movementKcal ? __('Active energy outside workouts') : __('Sync your watch to fill this in')" />
                <x-daily-stat icon="chart-bar" :label="__('Energy balance')" :value="$energy->balanceAvailable() ? ($energy->balanceKcal > 0 ? '+' : '').MetricFormatter::number($energy->balanceKcal).' '.__('kcal') : '—'"
                    :hint="$balanceHint" :href="$energy->balanceAvailable() ? null : ($needsProfile ? route('profile.edit') : route('measurements.index', ['add' => 1]))" />
            </div>
        </flux:card>
        <flux:card>
            <h2 class="rv-card-title">{{ __('Body metrics') }}</h2>
            <div class="rv-stats">
                <x-daily-stat icon="heart" :label="__('Body score')" :value="$bodyScore !== null ? $bodyScore.' / 100' : '—'" :href="route('measurements.index')" />
                <x-daily-stat icon="scale" :label="__('Body fat')" :value="$bodyFat !== null ? MetricFormatter::number($bodyFat).' %' : '—'" :href="route('measurements.index')" />
                <x-daily-stat icon="flag" :label="__('Active goals')" :value="$activeGoals" :hint="$activeGoals > 0 ? __('In progress') : __('Define one in Goals')" :href="route('goals.index')" />
            </div>
        </flux:card>
    </div>

    @if ($latestReading)
        <flux:card>
            <h2 class="rv-card-title">{{ __('Weight for reference') }}</h2>
            <div class="mt-4 grid grid-cols-3 gap-3">
                @foreach ([7, 30, 60] as $days)
                    @php($ref = $weightReferences[$days] ?? null)
                    <div>
                        <flux:text>{{ __(':n days ago', ['n' => $days]) }}</flux:text>
                        <flux:heading size="lg">{{ $ref ? MetricFormatter::number($ref['kg']).' kg' : '—' }}</flux:heading>
                        @if ($ref)
                            <flux:text class="text-xs">{{ \Illuminate\Support\Carbon::parse($ref['t'])->isoFormat('ll') }}</flux:text>
                        @endif
                    </div>
                @endforeach
            </div>
        </flux:card>
    @endif

    @if ($latestRestingHr || $latestBloodPressure)
        <flux:card>
            <flux:heading size="sm">{{ __('Heart & blood pressure') }}</flux:heading>
            <flux:text class="mt-1 text-xs text-zinc-500">{{ __('Synced from Apple Health (heart rate from your watch, blood pressure from a paired cuff).') }}</flux:text>
            <div class="mt-3 grid grid-cols-2 gap-4">
                <div>
                    <flux:subheading>{{ __('Resting heart rate') }}</flux:subheading>
                    <flux:heading size="lg" class="mt-1">{{ $latestRestingHr ? $latestRestingHr->primary_value . ' ' . __('bpm') : '—' }}</flux:heading>
                    @if ($latestRestingHr)
                        <flux:text class="text-xs text-zinc-400">{{ $latestRestingHr->measured_at->diffForHumans() }}</flux:text>
                    @endif
                </div>
                <div>
                    <flux:subheading>{{ __('Blood pressure') }}</flux:subheading>
                    <flux:heading size="lg" class="mt-1">{{ $latestBloodPressure ? $latestBloodPressure->primary_value . '/' . $latestBloodPressure->secondary_value . ' ' . __('mmHg') : '—' }}</flux:heading>
                    @if ($latestBloodPressure)
                        <flux:text class="text-xs text-zinc-400">{{ $latestBloodPressure->measured_at->diffForHumans() }}</flux:text>
                    @endif
                </div>
            </div>
        </flux:card>
    @endif

    <flux:card>
        <flux:heading size="sm">{{ __('Calorie deficit') }}</flux:heading>
        @if ($energy->balanceAvailable())
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ __('Eaten') }} {{ MetricFormatter::number($energy->foodKcal) }} {{ __('kcal') }}
                &middot; {{ __('Burned') }} {{ MetricFormatter::number($energy->bmrKcal + $energy->activeKcal()) }} {{ __('kcal') }}
                ({{ __('BMR') }} {{ MetricFormatter::number($energy->bmrKcal) }} + {{ __('exercise') }} {{ MetricFormatter::number($energy->exerciseKcal) }} + {{ __('movement') }} {{ MetricFormatter::number($energy->movementKcal) }})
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
        <flux:heading size="sm">{{ __('Deficit history') }}</flux:heading>

        @if ($projection->trendAvailable)
            <flux:text class="mt-1 text-sm text-zinc-500">
                @if ($projection->avgDailyBalanceKcal < 0)
                    {{ __('Across :days fully logged days you averaged a :kcal kcal daily deficit — about :rate kg per week.', ['days' => $projection->eligibleDays, 'kcal' => MetricFormatter::number(abs($projection->avgDailyBalanceKcal)), 'rate' => MetricFormatter::number(abs($projection->weeklyKgRate), 1)]) }}
                @else
                    {{ __('Across :days fully logged days you averaged a :kcal kcal daily surplus — about :rate kg per week of gain.', ['days' => $projection->eligibleDays, 'kcal' => MetricFormatter::number(abs($projection->avgDailyBalanceKcal)), 'rate' => MetricFormatter::number(abs($projection->weeklyKgRate), 1)]) }}
                @endif

                @if ($projection->etaDate !== null)
                    {{ __('Keep this rate and you would reach :target kg around :date.', ['target' => MetricFormatter::number($projection->goalTargetKg, 1), 'date' => \Illuminate\Support\Carbon::parse($projection->etaDate)->isoFormat('ll')]) }}
                @endif
            </flux:text>
        @else
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ __('Log your meals on at least 7 of the last 21 days to unlock your deficit trend and weight projections.') }}
            </flux:text>
        @endif

        @if ($projection->todayAvailable && $projection->remainingKcalToday !== null)
            <flux:text class="mt-2 text-sm">
                @if ($projection->remainingKcalToday >= 0)
                    {{ __('Today you can still eat about :left kcal and stay on your :deficit kcal target deficit.', ['left' => MetricFormatter::number($projection->remainingKcalToday), 'deficit' => MetricFormatter::number($projection->todayRequiredDeficitKcal)]) }}
                @else
                    {{ __('Today you are about :over kcal past your :deficit kcal target deficit — roughly :hours h of exercise would offset it.', ['over' => MetricFormatter::number(abs($projection->remainingKcalToday)), 'deficit' => MetricFormatter::number($projection->todayRequiredDeficitKcal), 'hours' => $projection->exerciseHoursToOffset]) }}
                @endif
            </flux:text>
        @endif

        @if (collect($deficitSeries)->contains(fn ($point) => $point['kcal'] !== null))
            <div class="mt-4 h-56">
                <canvas id="deficit-history" wire:ignore role="img" aria-label="{{ __('Deficit history') }}"></canvas>
            </div>
        @endif

        <flux:text class="mt-2 text-xs text-zinc-400">
            {{ __('Projections are estimates based on ~7,700 kcal per kg of body weight — not medical advice.') }}
        </flux:text>
    </flux:card>

    @script
    <script>
        const deficitCanvas = document.getElementById('deficit-history');
        const deficitSeries = @js($deficitSeries);

        if (deficitCanvas && window.Chart && deficitSeries.length) {
            new window.Chart(deficitCanvas, {
                type: 'bar',
                data: {
                    labels: deficitSeries.map(point => point.t),
                    datasets: [{
                        data: deficitSeries.map(point => point.kcal),
                        backgroundColor: deficitSeries.map(point =>
                            point.kcal !== null && point.kcal < 0 ? 'rgba(99, 140, 219, 0.85)' : 'rgba(245, 158, 11, 0.7)'
                        ),
                        borderRadius: 5,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (item) => item.raw === null ? '' : Number(item.raw).toLocaleString(document.documentElement.lang) + ' kcal',
                            },
                        },
                    },
                    scales: {
                        y: { ticks: { callback: (value) => Number(value).toLocaleString(document.documentElement.lang) } },
                        x: { ticks: { maxTicksLimit: 10 } },
                    },
                },
            });
        }
    </script>
    @endscript

</div>
