<?php

use App\Models\ScaleReading;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component
{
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
        return [
            'readings' => $this->recentReadings(),
        ];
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
}; ?>

<div class="space-y-6">
    <header class="flex items-end justify-between">
        <div>
            <flux:heading size="xl">{{ __('Measurements') }}</flux:heading>
            <flux:text>{{ __('Body composition readings from your Mi Scale 2.') }}</flux:text>
        </div>
    </header>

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
