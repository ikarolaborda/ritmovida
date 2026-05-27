<?php

use App\Services\Health\HistoryFeed;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public int $range = 30;

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function items(): array
    {
        $since = $this->range > 0 ? CarbonImmutable::now()->subDays($this->range)->startOfDay() : null;

        return app(HistoryFeed::class)->forUser(auth()->user(), $since);
    }

    public function with(): array
    {
        return [
            'ranges' => [7 => __(':n days', ['n' => 7]), 30 => __(':n days', ['n' => 30]), 60 => __(':n days', ['n' => 60]), 0 => __('All')],
        ];
    }
}; ?>

<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('History') }}</flux:heading>
            <flux:text>{{ __('Everything you have tracked, newest first.') }}</flux:text>
        </div>
        <flux:button.group>
            @foreach ($ranges as $value => $label)
                <flux:button size="sm" wire:click="$set('range', {{ $value }})" :variant="$range === $value ? 'primary' : 'filled'">{{ $label }}</flux:button>
            @endforeach
        </flux:button.group>
    </header>

    <flux:card>
        @if (empty($this->items))
            <flux:text class="text-sm text-zinc-500">{{ __('Nothing tracked in this period yet.') }}</flux:text>
        @else
            <div class="space-y-1">
                @foreach ($this->items as $i => $item)
                    <div class="flex items-start gap-3 border-zinc-100 py-3 dark:border-zinc-800 {{ $i > 0 ? 'border-t' : '' }}" wire:key="hist-{{ $i }}">
                        <flux:icon :icon="$item['icon']" class="mt-0.5 size-5 text-rose-500" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <flux:text variant="strong" class="text-sm">{{ $item['title'] }}</flux:text>
                                <flux:text class="shrink-0 text-xs text-zinc-500">{{ \Carbon\CarbonImmutable::parse($item['occurred_at'])->format('M j, H:i') }}</flux:text>
                            </div>
                            <flux:text class="text-sm text-zinc-500">{{ $item['summary'] }}</flux:text>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
