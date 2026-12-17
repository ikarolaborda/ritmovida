@use('App\Services\Health\MetricFormatter')

@props([
    'label',
    'value' => null,
    'unit' => '',
    'scale' => [0, 100],
    'bands' => [],
    'status' => null,
    'statusLabel' => null,
    'hint' => null,
])

@php
    [$gaugeMin, $gaugeMax] = $scale;
    $span = max(0.0001, (float) $gaugeMax - (float) $gaugeMin);

    $fillClasses = [
        'emerald' => 'bg-emerald-500',
        'amber' => 'bg-amber-500',
        'rose' => 'bg-rose-500',
        'sky' => 'bg-sky-500',
    ];

    $textClasses = [
        'emerald' => 'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300',
        'amber' => 'bg-amber-50 text-amber-800 dark:bg-amber-400/10 dark:text-amber-300',
        'rose' => 'bg-rose-50 text-rose-800 dark:bg-rose-400/10 dark:text-rose-300',
        'sky' => 'bg-sky-50 text-sky-800 dark:bg-sky-400/10 dark:text-sky-300',
    ];

    $markerPct = $value === null
        ? null
        : max(0.0, min(100.0, ((float) $value - (float) $gaugeMin) / $span * 100.0));

    $statusColor = 'emerald';
    foreach ($bands as $band) {
        if (($band[0] ?? null) === $status) {
            $statusColor = $band[3] ?? 'emerald';
        }
    }
@endphp

<flux:card class="flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:heading size="lg" level="2">{{ $label }}</flux:heading>
        @if ($value !== null && $statusLabel)
            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $textClasses[$statusColor] ?? '' }}">{{ $statusLabel }}</span>
        @endif
    </div>

    <div class="flex items-baseline gap-1">
        <span class="text-3xl font-semibold tracking-tight tabular-nums">{{ $value !== null ? MetricFormatter::number($value) : '—' }}</span>
        @if ($value !== null && $unit)
            <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $unit }}</span>
        @endif
    </div>

    <div class="relative mt-auto pt-1" aria-hidden="true">
        <div class="flex h-1.5 overflow-hidden rounded-full opacity-70">
            @foreach ($bands as $band)
                @php
                    $from = $band[1] === null ? (float) $gaugeMin : max((float) $gaugeMin, (float) $band[1]);
                    $to = $band[2] === null ? (float) $gaugeMax : min((float) $gaugeMax, (float) $band[2]);
                    $width = max(0.0, ($to - $from) / $span * 100.0);
                @endphp
                <div class="{{ $fillClasses[$band[3]] ?? 'bg-zinc-300' }}" style="width: {{ $width }}%"></div>
            @endforeach
        </div>

        @if ($markerPct !== null)
            <div class="absolute top-0 size-3.5 -translate-x-1/2 rounded-full border-2 border-white bg-zinc-900 shadow dark:border-zinc-900 dark:bg-white"
                 style="left: {{ $markerPct }}%"></div>
        @endif
    </div>

    @if ($hint)
        <flux:text class="text-xs text-zinc-500">{{ $hint }}</flux:text>
    @endif
</flux:card>
