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
    public ?float $glucose_value = null;

    public string $glucose_unit = 'mg/dL';

    public string $glucose_period = 'morning';

    public string $glucose_context = 'unspecified';

    public string $glucose_measured_at = '';

    public ?string $glucose_notes = null;

    public function mount(): void
    {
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
            ->limit(28)
            ->get();
    }
}; ?>

<div class="space-y-6">
    <header class="flex items-end justify-between">
        <div>
            <flux:heading size="xl">{{ __('Measurements') }}</flux:heading>
            <flux:text>{{ __('Body composition readings from your Mi Scale 2.') }}</flux:text>
        </div>
    </header>

    @if ($diabetesProfile)
        <flux:card class="space-y-5">
            <div>
                <flux:heading>{{ __('Morning and evening blood glucose') }}</flux:heading>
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

            <form wire:submit="logGlucose" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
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
                <div class="flex items-end">
                    <flux:button variant="primary" type="submit" class="w-full">{{ __('Save reading') }}</flux:button>
                </div>
                <flux:input wire:model="glucose_notes" :label="__('Optional context')" :placeholder="__('Meal, movement, symptoms…')" class="sm:col-span-2 lg:col-span-6" />
            </form>

            @if ($glucoseReadings->isNotEmpty())
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Measured') }}</flux:table.column>
                        <flux:table.column>{{ __('Period') }}</flux:table.column>
                        <flux:table.column>{{ __('Context') }}</flux:table.column>
                        <flux:table.column>{{ __('Blood glucose') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($glucoseReadings as $glucoseReading)
                            <flux:table.row :key="'glucose-'.$glucoseReading->id">
                                <flux:table.cell>{{ $glucoseReading->measured_at->timezone($diabetesProfile->timezone)->format('M j, Y H:i') }}</flux:table.cell>
                                <flux:table.cell>{{ __($glucoseReading->period === \App\Enums\GlucosePeriodEnum::Morning ? 'Morning' : 'Evening') }}</flux:table.cell>
                                <flux:table.cell>{{ __(match ($glucoseReading->measurement_context) {
                                    \App\Enums\GlucoseMeasurementContextEnum::Fasting => 'Fasting',
                                    \App\Enums\GlucoseMeasurementContextEnum::BeforeMeal => 'Before meal',
                                    \App\Enums\GlucoseMeasurementContextEnum::AfterMeal => 'After meal',
                                    \App\Enums\GlucoseMeasurementContextEnum::Bedtime => 'Bedtime',
                                    default => 'Not specified',
                                }) }}</flux:table.cell>
                                <flux:table.cell variant="strong">
                                    {{ $glucoseReading->value_mg_dl }} mg/dL
                                    <span class="text-zinc-500">({{ $glucoseReading->valueInMillimolesPerLiter() }} mmol/L)</span>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @else
        <flux:card class="flex items-center justify-between gap-4">
            <div>
                <flux:heading>{{ __('Blood glucose tracking') }}</flux:heading>
                <flux:text>{{ __('Users with diabetes can enable morning and evening tracking in their profile.') }}</flux:text>
            </div>
            <flux:button :href="route('profile.edit')" wire:navigate variant="ghost">{{ __('Set up') }}</flux:button>
        </flux:card>
    @endif

    <livewire:scale.connect />

    <flux:card>
        <flux:heading>{{ __('Recent readings') }}</flux:heading>

        @if ($readings->isEmpty())
            <flux:text class="mt-1 text-sm text-zinc-500">
                {{ __('Once you ingest a reading it will appear here. Pair your scale above, or run the Python sidecar.') }}
            </flux:text>
        @else
            <flux:table class="mt-4">
                <flux:table.columns>
                    <flux:table.column>{{ __('Measured') }}</flux:table.column>
                    <flux:table.column>{{ __('Weight') }}</flux:table.column>
                    <flux:table.column>{{ __('Body fat') }}</flux:table.column>
                    <flux:table.column>{{ __('Water') }}</flux:table.column>
                    <flux:table.column>{{ __('BMI') }}</flux:table.column>
                    <flux:table.column>{{ __('Impedance') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($readings as $reading)
                        <flux:table.row :key="$reading->id">
                            <flux:table.cell>{{ $reading->measured_at->format('M j, Y H:i') }}</flux:table.cell>
                            <flux:table.cell variant="strong">{{ $reading->weightInKg() }} kg</flux:table.cell>
                            <flux:table.cell>{{ $reading->bodyComposition?->body_fat_pct ? $reading->bodyComposition->body_fat_pct . ' %' : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $reading->bodyComposition?->water_pct ? $reading->bodyComposition->water_pct . ' %' : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $reading->bodyComposition?->bmi ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $reading->impedance_ohm ? $reading->impedance_ohm . ' Ω' : '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:button :href="route('measurements.show', $reading)" wire:navigate variant="ghost" size="sm" icon="chevron-right">{{ __('Details') }}</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>
</div>
