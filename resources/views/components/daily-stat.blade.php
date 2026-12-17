@props(['label', 'icon', 'value', 'hint' => null, 'href' => null])

<div class="relative flex items-center gap-3 py-3">
    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-(--rv-soft)">
        <flux:icon :name="$icon" class="size-4.5" />
    </span>
    <div class="min-w-0">
        @if ($href)
            <a href="{{ $href }}" wire:navigate class="font-medium after:absolute after:inset-0 hover:underline">{{ $label }}</a>
        @else
            <span class="font-medium">{{ $label }}</span>
        @endif
        @if ($hint)
            <p class="text-xs text-(--rv-muted)">{{ $hint }}</p>
        @endif
    </div>
    <strong class="ms-auto shrink-0 font-semibold tabular-nums">{{ $value }}</strong>
</div>
