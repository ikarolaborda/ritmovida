@props([
    'label',
    'value' => null,
    'unit' => '',
    'hint' => null,
])

<flux:card class="space-y-1">
    <flux:subheading>{{ $label }}</flux:subheading>
    <div class="flex items-baseline gap-1">
        <span class="text-2xl font-semibold tabular-nums">{{ $value !== null && $value !== '' ? $value : '—' }}</span>
        @if (($value !== null && $value !== '') && $unit)
            <span class="text-sm text-zinc-500">{{ $unit }}</span>
        @endif
    </div>
    @if ($hint)
        <flux:text class="text-xs text-zinc-500">{{ $hint }}</flux:text>
    @endif
</flux:card>
