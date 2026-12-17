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

<div class="space-y-5">
    <header class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('History') }}</flux:heading>
            <flux:text>{{ __('Everything you have tracked, newest first.') }}</flux:text>
        </div>
        <div class="rv-segments w-full sm:w-[22rem]" role="group" aria-label="{{ __('Period') }}">
            @foreach ($ranges as $value => $label)
                <button type="button" wire:click="$set('range', {{ $value }})" aria-pressed="{{ $range === $value ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
    </header>

    <div class="space-y-4" wire:loading.class="opacity-60" wire:target="range" aria-live="polite">
        @forelse (collect($this->items)->groupBy(fn ($item) => substr($item['occurred_at'], 0, 10)) as $date => $entries)
            <flux:card wire:key="history-{{ $date }}">
                <flux:heading level="2" size="lg" class="mb-2">{{ \Carbon\CarbonImmutable::parse($date)->isoFormat('dddd, ll') }}</flux:heading>
                <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($entries as $entry)
                        <li class="flex items-center gap-3 py-3 last:pb-0" wire:key="event-{{ $date }}-{{ $entry['kind'] }}-{{ $loop->index }}">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-[#638cdb]/10 text-[#5077bd] dark:text-blue-300">
                                <flux:icon :icon="$entry['icon']" class="size-5" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline justify-between gap-3">
                                    <flux:text variant="strong">{{ $entry['title'] }}</flux:text>
                                    <time datetime="{{ $entry['occurred_at'] }}" class="shrink-0 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                                        {{ \Carbon\CarbonImmutable::parse($entry['occurred_at'])->format('H:i') }}
                                    </time>
                                </div>
                                <flux:text class="wrap-anywhere">{{ $entry['summary'] }}</flux:text>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </flux:card>
        @empty
            <flux:card class="flex flex-col items-center gap-4 text-center">
                <span class="mt-4 grid size-14 place-items-center rounded-full bg-zinc-100 dark:bg-zinc-800">
                    <flux:icon.clock class="size-7 text-[#638cdb] dark:text-blue-300" />
                </span>
                <flux:text>{{ __('Nothing tracked in this period yet.') }}</flux:text>
                <div class="mb-4 flex flex-wrap justify-center gap-2">
                    <flux:button :href="route('meals.index', ['add' => 1])" wire:navigate size="sm" icon="plus">{{ __('Log a meal') }}</flux:button>
                    <flux:button :href="route('workouts.index', ['add' => 1])" wire:navigate size="sm" icon="plus">{{ __('Log a workout') }}</flux:button>
                </div>
            </flux:card>
        @endforelse
    </div>
</div>
