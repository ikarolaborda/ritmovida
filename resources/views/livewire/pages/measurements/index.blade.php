<?php

use App\Actions\Glucose\StoreBloodGlucoseReading;
use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use App\Enums\GlucoseUnitEnum;
use App\Models\BloodGlucoseReading;
use App\Models\ScaleReading;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component
{
    public bool $pairingFirst = false;

    public ?float $glucose_value = null;

    public string $glucose_unit = 'mg/dL';

    public string $glucose_period = 'morning';

    public string $glucose_context = 'unspecified';

    public string $glucose_measured_at = '';

    public ?string $glucose_notes = null;

    public function mount(): void
    {
        $this->pairingFirst = request()->boolean('add');
        $timezone = auth()->user()->profile?->timezone ?? config('heartbeat.timezone', 'UTC');

        $this->glucose_measured_at = now($timezone)->format('Y-m-d\TH:i');
        $this->glucose_period = now($timezone)->hour < 15
            ? GlucosePeriodEnum::Morning->value
            : GlucosePeriodEnum::Evening->value;
    }

    /**
     * Re-render (and re-run with()) whenever the Web Bluetooth or sidecar
     * pipeline ingests a new reading so the list reflects it immediately.
     */
    #[On('scale-reading-ingested')]
    public function onReadingIngested(): void
    {
        //
    }

    public function with(): array
    {
        $profile = auth()->user()->profile;

        return [
            'readings' => $this->recentReadings(),
            'diabetesProfile' => $profile?->is_diabetic ? $profile : null,
            'glucoseReadings' => $profile?->is_diabetic ? $this->recentGlucoseReadings() : collect(),
        ];
    }

    public function logGlucose(StoreBloodGlucoseReading $storeReading): void
    {
        $user = auth()->user();

        if (! $user->profile?->is_diabetic) {
            $this->addError('glucose_value', __('Enable diabetes tracking in your profile first.'));

            return;
        }

        $valueRange = $this->glucose_unit === GlucoseUnitEnum::MillimolesPerLiter->value
            ? 'between:1.1,55.5'
            : 'between:20,1000';

        $data = $this->validate([
            'glucose_value' => ['required', 'numeric', $valueRange],
            'glucose_unit' => ['required', Rule::enum(GlucoseUnitEnum::class)],
            'glucose_period' => ['required', Rule::enum(GlucosePeriodEnum::class)],
            'glucose_context' => ['required', Rule::enum(GlucoseMeasurementContextEnum::class)],
            'glucose_measured_at' => ['required', 'date'],
            'glucose_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $reading = $storeReading->execute(
            user: $user,
            measuredAt: $data['glucose_measured_at'],
            period: GlucosePeriodEnum::from($data['glucose_period']),
            measurementContext: GlucoseMeasurementContextEnum::from($data['glucose_context']),
            value: (float) $data['glucose_value'],
            unit: GlucoseUnitEnum::from($data['glucose_unit']),
            notes: $data['glucose_notes'],
        );

        $this->reset('glucose_value', 'glucose_notes');

        session()->flash('glucose-status', __('Blood glucose reading saved.'));

        if ($reading->value_mg_dl < 54) {
            session()->flash('glucose-warning', __('This reading is very low. Follow your hypoglycemia plan now. If you cannot safely treat yourself, are confused, faint, or have a seizure, call emergency services.'));
        } elseif ($reading->value_mg_dl < 70) {
            session()->flash('glucose-warning', __('This reading is low. Follow your clinician-provided hypoglycemia plan and recheck as instructed.'));
        }
    }

    /**
     * @return Collection<int, ScaleReading>
     */
    private function recentReadings(): Collection
    {
        return ScaleReading::query()
            ->where('user_id', auth()->id())
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }

    /**
     * @return Collection<int, BloodGlucoseReading>
     */
    private function recentGlucoseReadings(): Collection
    {
        return BloodGlucoseReading::query()
            ->where('user_id', auth()->id())
            ->orderByDesc('measured_at')
            ->orderByDesc('id')
            ->limit(28)
            ->get();
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    <header>
        <flux:heading size="xl" level="1">{{ __('Measurements') }}</flux:heading>
        <flux:text>{{ __('Body composition readings from your Mi Scale 2.') }}</flux:text>
    </header>

    @if ($diabetesProfile)
        <flux:card class="space-y-5">
            <div>
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Morning and evening blood glucose') }}</flux:heading>
                <flux:text class="mt-1">
                    {{ __('A simple journal for patterns and coaching. It does not replace CGM, finger-stick checks, or the schedule prescribed by your care team.') }}
                </flux:text>
            </div>

            @if (session('glucose-status'))
                <flux:callout variant="success" icon="check-circle" :heading="session('glucose-status')" />
            @endif
            @if (session('glucose-warning'))
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="session('glucose-warning')" />
            @endif

            <form wire:submit="logGlucose" class="space-y-4">
                <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="grid grid-cols-2 items-end gap-3 sm:col-span-2 xl:col-span-1">
                        <flux:input
                            wire:model="glucose_value"
                            :label="__('Blood glucose')"
                            type="number"
                            :step="$glucose_unit === 'mmol/L' ? '0.1' : '1'"
                            required
                        />
                        <flux:select wire:model.live="glucose_unit" :label="__('Unit')">
                            <flux:select.option value="mg/dL">mg/dL</flux:select.option>
                            <flux:select.option value="mmol/L">mmol/L</flux:select.option>
                        </flux:select>
                    </div>
                    <flux:select wire:model="glucose_period" :label="__('Daily period')">
                        <flux:select.option value="morning">{{ __('Morning') }}</flux:select.option>
                        <flux:select.option value="evening">{{ __('Evening') }}</flux:select.option>
                    </flux:select>
                    <flux:select wire:model="glucose_context" :label="__('Measurement context')">
                        <flux:select.option value="unspecified">{{ __('Not specified') }}</flux:select.option>
                        <flux:select.option value="fasting">{{ __('Fasting') }}</flux:select.option>
                        <flux:select.option value="before_meal">{{ __('Before meal') }}</flux:select.option>
                        <flux:select.option value="after_meal">{{ __('After meal') }}</flux:select.option>
                        <flux:select.option value="bedtime">{{ __('Bedtime') }}</flux:select.option>
                    </flux:select>
                    <flux:input wire:model="glucose_measured_at" :label="__('Measured at')" type="datetime-local" required />
                    <div class="xl:col-span-2">
                        <flux:input wire:model="glucose_notes" :label="__('Optional context')" :placeholder="__('Meal, movement, symptoms…')" />
                    </div>
                </div>
                <flux:button variant="primary" type="submit">{{ __('Save reading') }}</flux:button>
            </form>

            @if ($glucoseReadings->isNotEmpty())
                <ul class="max-h-80 divide-y divide-zinc-100 overflow-y-auto border-t border-zinc-100 dark:divide-zinc-800 dark:border-zinc-800">
                    @foreach ($glucoseReadings as $glucoseReading)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3 last:pb-0" wire:key="glucose-{{ $glucoseReading->id }}">
                            <div>
                                <time datetime="{{ $glucoseReading->measured_at->toIso8601String() }}" class="text-sm font-medium tabular-nums">
                                    {{ $glucoseReading->measured_at->timezone($diabetesProfile->timezone ?? config('heartbeat.timezone'))->isoFormat('ll, HH:mm') }}
                                </time>
                                <flux:text>
                                    {{ __($glucoseReading->period === \App\Enums\GlucosePeriodEnum::Morning ? 'Morning' : 'Evening') }}
                                    · {{ __(match ($glucoseReading->measurement_context) {
                                        \App\Enums\GlucoseMeasurementContextEnum::Fasting => 'Fasting',
                                        \App\Enums\GlucoseMeasurementContextEnum::BeforeMeal => 'Before meal',
                                        \App\Enums\GlucoseMeasurementContextEnum::AfterMeal => 'After meal',
                                        \App\Enums\GlucoseMeasurementContextEnum::Bedtime => 'Bedtime',
                                        default => 'Not specified',
                                    }) }}
                                </flux:text>
                            </div>
                            <div class="text-sm font-medium tabular-nums">
                                {{ $glucoseReading->value_mg_dl }} mg/dL
                                <span class="text-zinc-500 dark:text-zinc-400">({{ MetricFormatter::number($glucoseReading->valueInMillimolesPerLiter()) }} mmol/L)</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>
    @endif

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(20rem,1fr)]">
        <flux:card>
            <flux:heading size="lg" level="2">{{ __('Recent readings') }}</flux:heading>
            @if ($readings->isEmpty())
                <div class="flex flex-col items-center gap-3 py-6 text-center">
                    <span class="grid size-12 place-items-center rounded-full bg-[#638cdb]/10 text-(--rv-blue)">
                        <flux:icon.scale class="size-6" />
                    </span>
                    <flux:text class="max-w-sm">{{ __('Your readings will appear here once you pair your scale and weigh yourself.') }}</flux:text>
                </div>
            @else
                <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($readings as $reading)
                        <li class="space-y-3 py-4 last:pb-0" wire:key="reading-{{ $reading->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <time class="text-sm text-zinc-500 dark:text-zinc-400" datetime="{{ $reading->measured_at->toIso8601String() }}">
                                        {{ $reading->measured_at->isoFormat('ll, HH:mm') }}
                                    </time>
                                    <div class="text-2xl font-semibold tracking-tight tabular-nums">{{ MetricFormatter::number($reading->weightInKg()) }} kg</div>
                                </div>
                                <flux:button :href="route('measurements.show', $reading)" wire:navigate variant="filled" size="sm" icon:trailing="chevron-right">{{ __('Details') }}</flux:button>
                            </div>
                            @if ($reading->bodyComposition || $reading->impedance_ohm !== null)
                                <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                                    @foreach ([
                                        __('Body fat') => [$reading->bodyComposition?->body_fat_pct, '%'],
                                        __('Water') => [$reading->bodyComposition?->water_pct, '%'],
                                        __('BMI') => [$reading->bodyComposition?->bmi, ''],
                                        __('Impedance') => [$reading->impedance_ohm, 'Ω'],
                                    ] as $label => [$value, $unit])
                                        <div>
                                            <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                                            <dd class="mt-1 font-medium tabular-nums">{{ $value !== null ? trim(MetricFormatter::number($value).' '.$unit) : '—' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>

        <div @class(['min-w-0 space-y-4', 'max-xl:order-first' => $readings->isEmpty() || $pairingFirst])>
            <livewire:scale.connect :key="'measurements-scale'" />
            @unless ($diabetesProfile)
                <flux:card>
                    <flux:heading size="lg" level="2">{{ __('Blood glucose tracking') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Users with diabetes can enable morning and evening tracking in their profile.') }}</flux:text>
                    <flux:button :href="route('profile.edit')" wire:navigate class="mt-4" variant="filled" icon:trailing="arrow-right">{{ __('Set up') }}</flux:button>
                </flux:card>
            @endunless
        </div>
    </div>
</div>
