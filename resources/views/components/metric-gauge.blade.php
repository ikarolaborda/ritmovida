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
        'emerald' => 'text-emerald-600 dark:text-emerald-400',
        'amber' => 'text-amber-600 dark:text-amber-400',
        'rose' => 'text-rose-600 dark:text-rose-400',
        'sky' => 'text-sky-600 dark:text-sky-400',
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

<flux:card class="space-y-3">
    <div class="flex items-baseline justify-between gap-2">
        <flux:subheading>{{ $label }}</flux:subheading>
        @if ($value !== null && $statusLabel)
            <span class="text-xs font-medium {{ $textClasses[$statusColor] ?? '' }}">{{ $statusLabel }}</span>
        @endif
    </div>

    <div class="flex items-baseline gap-1">
        <span class="text-2xl font-semibold tabular-nums">{{ $value !== null ? $value : '—' }}</span>
        @if ($value !== null && $unit)
            <span class="text-sm text-zinc-500">{{ $unit }}</span>
        @endif
    </div>

    <div class="relative pt-1">
        <div class="flex h-2 overflow-hidden rounded-full">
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
            <div class="absolute -top-0.5 size-3 -translate-x-1/2 rounded-full border-2 border-white bg-zinc-900 shadow dark:border-zinc-900 dark:bg-white"
                 style="left: {{ $markerPct }}%"></div>
        @endif
    </div>

    @if ($hint)
        <flux:text class="text-xs text-zinc-500">{{ $hint }}</flux:text>
    @endif
</flux:card>
