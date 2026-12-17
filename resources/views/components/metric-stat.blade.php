@props([
    'label',
    'value' => null,
    'unit' => '',
    'hint' => null,
])

<flux:card class="space-y-2">
    <flux:heading size="lg" level="2">{{ $label }}</flux:heading>
    <div class="flex items-baseline gap-1">
        <span class="text-3xl font-semibold tracking-tight tabular-nums">{{ $value !== null && $value !== '' ? $value : '—' }}</span>
        @if (($value !== null && $value !== '') && $unit)
            <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $unit }}</span>
        @endif
    </div>
    @if ($hint)
        <flux:text class="text-sm text-zinc-500">{{ $hint }}</flux:text>
    @endif
</flux:card>
