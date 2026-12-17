<?php

use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use App\Models\ScaleReading;
use App\Services\Health\BodyMetricGuide;
use Livewire\Volt\Component;

new class extends Component
{
    public ScaleReading $reading;

    public function mount(ScaleReading $reading): void
    {
        abort_unless($reading->user_id === auth()->id(), 403);

        $this->reading = $reading->load('bodyComposition');
    }

    public function with(): array
    {
        $bc = $this->reading->bodyComposition;
        $sex = auth()->user()->profile?->sex;

        return [
            'composition' => $bc,
            'bodyType' => $bc?->body_type,
            'gauges' => $bc !== null ? $this->buildGauges($bc, $sex) : [],
            'stats' => $bc !== null ? $this->buildStats($bc) : [],
            'targetRange' => $this->targetRange($bc, $sex),
        ];
    }

    /**
     * Lean-preserving target band, shown only when the user is explicitly
     * working on recomposition (an active muscle-mass or body-fat goal) so the
     * default detail page stays uncluttered for everyone else.
     *
     * @return array{min_kg: float, max_kg: float, bf_min: float, bf_max: float}|null
     */
    private function targetRange(?\App\Models\BodyComposition $bc, ?\App\Enums\SexEnum $sex): ?array
    {
        $range = BodyMetricGuide::targetWeightRangeGrams($bc?->fat_free_mass_g, $sex);

        if ($range === null || ! $this->hasRecompositionGoal()) {
            return null;
        }

        return [
            'min_kg' => round($range['min_g'] / 1000, 1),
            'max_kg' => round($range['max_g'] / 1000, 1),
            'bf_min' => $range['body_fat_pct_min'],
            'bf_max' => $range['body_fat_pct_max'],
        ];
    }

    private function hasRecompositionGoal(): bool
    {
        return Goal::query()
            ->where('user_id', auth()->id())
            ->where('status', GoalStatusEnum::Active->value)
            ->whereIn('type', [GoalTypeEnum::MuscleMass->value, GoalTypeEnum::BodyFat->value])
            ->exists();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildGauges(\App\Models\BodyComposition $bc, ?\App\Enums\SexEnum $sex): array
    {
        $statusLabels = $this->statusLabels();

        $metrics = [
            ['key' => 'bmi', 'label' => __('BMI'), 'unit' => '', 'value' => $bc->bmi],
            ['key' => 'body_fat_pct', 'label' => __('Body fat'), 'unit' => '%', 'value' => $bc->body_fat_pct],
            ['key' => 'water_pct', 'label' => __('Water'), 'unit' => '%', 'value' => $bc->water_pct],
            ['key' => 'protein_pct', 'label' => __('Protein'), 'unit' => '%', 'value' => $bc->protein_pct],
            ['key' => 'visceral_fat', 'label' => __('Visceral fat'), 'unit' => '', 'value' => $bc->visceral_fat],
            ['key' => 'ffmi_normalized', 'label' => __('FFMI (normalized)'), 'unit' => '', 'value' => $bc->ffmi_normalized],
        ];

        $gauges = [];

        foreach ($metrics as $metric) {
            $value = $metric['value'] !== null ? (float) $metric['value'] : null;
            $status = BodyMetricGuide::classify($metric['key'], $value, $sex);

            $gauges[] = [
                'label' => $metric['label'],
                'value' => $value,
                'unit' => $metric['unit'],
                'scale' => BodyMetricGuide::scale($metric['key']),
                'bands' => BodyMetricGuide::bands($metric['key'], $sex),
                'status' => $status,
                'statusLabel' => $status !== null ? ($statusLabels[$status] ?? null) : null,
            ];
        }

        return $gauges;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildStats(\App\Models\BodyComposition $bc): array
    {
        return [
            ['label' => __('Muscle'), 'value' => $bc->muscle_mass_g !== null ? round($bc->muscle_mass_g / 1000, 2) : null, 'unit' => 'kg'],
            ['label' => __('Fat-free mass'), 'value' => $bc->fat_free_mass_g !== null ? round($bc->fat_free_mass_g / 1000, 1) : null, 'unit' => 'kg'],
            ['label' => __('Bone mass'), 'value' => $bc->bone_mass_g !== null ? round($bc->bone_mass_g / 1000, 2) : null, 'unit' => 'kg'],
            ['label' => __('Basal metabolism'), 'value' => $bc->bmr_kcal, 'unit' => 'kcal'],
            ['label' => __('Metabolic age'), 'value' => $bc->metabolic_age, 'unit' => __('years')],
            [
                'label' => __('Reference weight (BMI 22)'),
                'value' => $bc->ideal_weight_g !== null ? round($bc->ideal_weight_g / 1000, 1) : null,
                'unit' => 'kg',
                'hint' => __('Height-based population reference, not a personal target.'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'low' => __('Low'),
            'normal' => __('Normal'),
            'increased' => __('Increased'),
            'high' => __('High'),
            'insufficient' => __('Insufficient'),
            'great' => __('Great'),
            'optimal' => __('Optimal'),
        ];
    }

    public function bodyTypeLabel(?string $type): ?string
    {
        return match ($type) {
            'lean' => __('Lean'),
            'balanced' => __('Balanced'),
            'muscular' => __('Muscular'),
            'thick_set' => __('Thick-set'),
            'lacks_exercise' => __('Lacks exercise'),
            'overweight' => __('Overweight'),
            'obese' => __('Obese'),
            default => null,
        };
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    <header>
        <flux:button :href="route('measurements.index')" wire:navigate variant="ghost" size="sm" icon="arrow-left" class="-ms-3">
            {{ __('Measurements') }}
        </flux:button>
        <flux:heading size="xl" level="1" class="mt-2">{{ $reading->measured_at->isoFormat('ll, HH:mm') }}</flux:heading>
    </header>

    <flux:card class="flex flex-wrap items-center justify-between gap-5">
        <div>
            <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Weight') }}</flux:heading>
            <div class="mt-2 text-4xl font-semibold tracking-tight tabular-nums">{{ MetricFormatter::number($reading->weightInKg()) }} kg</div>
        </div>
        @if ($this->bodyTypeLabel($bodyType))
            <span class="rounded-full bg-zinc-100 px-3 py-1 text-sm dark:bg-zinc-800">{{ $this->bodyTypeLabel($bodyType) }}</span>
        @endif
        @if ($composition?->body_score !== null)
            <div>
                <flux:heading size="lg" level="2">{{ __('Body score') }}</flux:heading>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tracking-tight tabular-nums">{{ $composition->body_score }}</span>
                    <span class="text-sm text-zinc-500 dark:text-zinc-400">/ 100</span>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                    <div class="h-full rounded-full bg-[#638cdb]" style="width: {{ $composition->body_score }}%"></div>
                </div>
            </div>
        @endif
    </flux:card>

    @if ($composition === null || $composition->bmi === null)
        <flux:callout variant="secondary" icon="user">
            <flux:callout.heading>{{ __('Complete your profile to unlock body metrics') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Body fat, muscle, water, and BMI need your height, date of birth, and sex. Without them the scale can only record weight.') }}
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('profile.edit')" wire:navigate size="sm">{{ __('Complete profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($gauges as $gauge)
                <x-metric-gauge
                    :label="$gauge['label']"
                    :value="$gauge['value']"
                    :unit="$gauge['unit']"
                    :scale="$gauge['scale']"
                    :bands="$gauge['bands']"
                    :status="$gauge['status']"
                    :status-label="$gauge['statusLabel']"
                />
            @endforeach
        </div>

        @if ($targetRange !== null)
            <x-metric-stat
                :label="__('Target weight range')"
                :value="MetricFormatter::number($targetRange['min_kg'], 1).'–'.MetricFormatter::number($targetRange['max_kg'], 1)"
                unit="kg"
                :hint="__('Keeps your current lean mass at a :min–:max% body-fat band. Estimated from scale readings — best used for trends.', ['min' => $targetRange['bf_min'], 'max' => $targetRange['bf_max']])"
            />
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($stats as $stat)
                <x-metric-stat :label="$stat['label']" :value="$stat['value'] !== null ? MetricFormatter::number($stat['value']) : null" :unit="$stat['unit']" :hint="$stat['hint'] ?? null" />
            @endforeach
        </div>
    @endif
</div>
