<?php

use App\Enums\GoalPeriodEnum;
use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use App\Services\Health\GoalProgressCalculator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $type = 'weight';

    public ?string $targetValue = null;

    public string $period = 'weekly';

    public string $startsOn = '';

    public ?string $endsOn = null;

    public string $status = 'active';

    public function mount(): void
    {
        $this->startsOn = now()->toDateString();
        $this->showForm = request()->boolean('add');
    }

    public function newGoal(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'type', 'targetValue', 'period', 'endsOn', 'status']);
        $this->type = 'weight';
        $this->period = 'weekly';
        $this->status = 'active';
        $this->startsOn = now()->toDateString();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $goal = Goal::query()->where('user_id', auth()->id())->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $goal->id;
        $this->type = $goal->type->value;
        $this->targetValue = (string) $goal->target_value;
        $this->period = $goal->period->value;
        $this->startsOn = $goal->starts_on->toDateString();
        $this->endsOn = $goal->ends_on?->toDateString();
        $this->status = $goal->status->value;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'type' => ['required', Rule::in(array_column(GoalTypeEnum::cases(), 'value'))],
            'targetValue' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'period' => ['required', Rule::in(array_column(GoalPeriodEnum::cases(), 'value'))],
            'startsOn' => ['required', 'date'],
            'endsOn' => ['nullable', 'date', 'after_or_equal:startsOn'],
            'status' => ['required', Rule::in(array_column(GoalStatusEnum::cases(), 'value'))],
        ]);

        // One active goal per type keeps progress and the coach unambiguous.
        if ($data['status'] === GoalStatusEnum::Active->value) {
            $clash = Goal::query()
                ->where('user_id', auth()->id())
                ->where('type', $data['type'])
                ->where('status', GoalStatusEnum::Active->value)
                ->when($this->editingId !== null, fn ($q) => $q->whereKeyNot($this->editingId))
                ->exists();

            if ($clash) {
                $this->addError('type', __('You already have an active goal of this type.'));

                return;
            }
        }

        $goal = $this->editingId !== null
            ? Goal::query()->where('user_id', auth()->id())->findOrFail($this->editingId)
            : new Goal;

        $goal->forceFill([
            'user_id' => auth()->id(),
            'type' => $data['type'],
            'target_value' => $data['targetValue'],
            'period' => $data['period'],
            'starts_on' => $data['startsOn'],
            'ends_on' => $data['endsOn'] ?: null,
            'status' => $data['status'],
        ])->save();

        session()->flash('status', __('Goal saved.'));
        $this->showForm = false;
        $this->reset(['editingId']);
    }

    public function delete(int $id): void
    {
        Goal::query()->where('user_id', auth()->id())->findOrFail($id)->delete();

        if ($this->editingId === $id) {
            $this->reset(['editingId', 'showForm']);
        }

        session()->flash('status', __('Goal removed.'));
    }

    /**
     * @return Collection<int, Goal>
     */
    #[Computed]
    public function goals(): Collection
    {
        return Goal::query()
            ->where('user_id', auth()->id())
            ->orderByRaw("status = 'active' desc")
            ->orderByDesc('starts_on')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function progress(Goal $goal): array
    {
        return app(GoalProgressCalculator::class)->forGoal($goal);
    }

    public function with(): array
    {
        return [
            'goalTypes' => GoalTypeEnum::cases(),
            'goalPeriods' => GoalPeriodEnum::cases(),
            'goalStatuses' => GoalStatusEnum::cases(),
        ];
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ __('Goals') }}</flux:heading>
            <flux:text>{{ __('Targets the coach will optimize for.') }}</flux:text>
        </div>
        @unless ($showForm)
            <flux:button wire:cloak wire:click="newGoal" variant="primary" icon="plus">{{ __('Add goal') }}</flux:button>
        @endunless
    </header>

    @if ($showForm)
        <flux:card wire:key="goal-form-{{ $editingId ?? 'new' }}">
            <flux:heading level="2" size="lg">{{ $editingId ? __('Edit goal') : __('Add goal') }}</flux:heading>
            <form wire:submit="save" class="mt-5 space-y-5">
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <flux:select wire:model="type" :label="__('Type')">
                        @foreach ($goalTypes as $goalType)
                            <flux:select.option value="{{ $goalType->value }}">{{ $goalType->label() }} ({{ __($goalType->unit()) }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-3 sm:contents">
                        <flux:input wire:model="targetValue" :label="__('Target')" type="number" min="0.01" step="0.01" max="1000000" required />
                        <flux:select wire:model="period" :label="__('Period')">
                            @foreach ($goalPeriods as $goalPeriod)
                                <flux:select.option value="{{ $goalPeriod->value }}">{{ $goalPeriod->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:input wire:model="startsOn" :label="__('Start date')" type="date" required />
                    <flux:input wire:model="endsOn" :label="__('End date')" type="date" />
                    <flux:select wire:model="status" :label="__('Status')">
                        @foreach ($goalStatuses as $goalStatus)
                            <flux:select.option value="{{ $goalStatus->value }}">{{ $goalStatus->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                    <flux:button type="button" wire:click="$set('showForm', false)" variant="ghost">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    @if ($this->goals->isNotEmpty())
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($this->goals as $goal)
                @php($progress = $this->progress($goal))
                <flux:card class="flex min-w-0 flex-col gap-4" wire:key="goal-{{ $goal->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading level="2" size="lg" class="rv-card-title">{{ $progress['label'] }}</flux:heading>
                        <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-3 py-1 text-xs dark:bg-zinc-800">
                            @if ($goal->status === \App\Enums\GoalStatusEnum::Achieved || ($goal->status === \App\Enums\GoalStatusEnum::Active && $progress['achieved']))
                                <flux:icon.check-circle class="size-4 text-emerald-600 dark:text-emerald-400" />
                                {{ __('Achieved') }}
                            @else
                                <flux:icon.flag class="size-4 text-zinc-500 dark:text-zinc-400" />
                                {{ $goal->status->label() }}
                            @endif
                        </span>
                    </div>
                    <div class="flex flex-wrap items-baseline justify-between gap-2 tabular-nums">
                        <div class="flex flex-wrap items-baseline gap-2">
                            <span class="text-3xl font-semibold tracking-tight">{{ $progress['current_value'] !== null ? MetricFormatter::number($progress['current_value']) : '—' }}</span>
                            <span class="text-sm text-zinc-500 dark:text-zinc-400">/ {{ MetricFormatter::number($progress['target_value']) }} {{ __($progress['unit']) }}</span>
                        </div>
                        @if ($progress['progress_percent'] !== null)
                            <span class="text-sm font-medium">{{ $progress['progress_percent'] }}%</span>
                        @elseif ($progress['delta'] !== null)
                            <span class="text-sm text-[#5077bd] dark:text-blue-300">{{ $progress['delta'] > 0 ? '+' : '' }}{{ MetricFormatter::number($progress['delta']) }} {{ __($progress['unit']) }}</span>
                        @endif
                    </div>
                    @if ($progress['progress_percent'] !== null)
                        <div role="progressbar" aria-label="{{ $progress['label'] }}" aria-valuenow="{{ $progress['progress_percent'] }}" class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                            <div class="h-full rounded-full bg-[#638cdb]" style="width: {{ $progress['progress_percent'] }}%"></div>
                        </div>
                    @endif
                    <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                        <div>
                            <flux:text>{{ $goal->period->label() }} @if ($progress['achieved'] && $goal->status === \App\Enums\GoalStatusEnum::Active) · {{ $goal->status->label() }} @endif</flux:text>
                            @if ($progress['as_of'])
                                <flux:text class="text-xs">{{ __('As of :date', ['date' => \Carbon\CarbonImmutable::parse($progress['as_of'])->isoFormat('ll')]) }}</flux:text>
                            @endif
                        </div>
                        <div class="flex items-center gap-1">
                            <flux:button wire:click="edit({{ $goal->id }})" variant="ghost" icon="pencil-square" :aria-label="__('Edit goal').' · '.$progress['label']" />
                            <flux:button wire:click="delete({{ $goal->id }})" wire:confirm="{{ __('Remove this goal?') }}" variant="ghost" icon="trash" :aria-label="__('Delete').' · '.$progress['label']" />
                        </div>
                    </div>
                </flux:card>
            @endforeach
        </div>
    @elseif (! $showForm)
        <flux:card class="flex flex-col items-center gap-4 text-center">
            <span class="mt-4 grid size-14 place-items-center rounded-full bg-[#638cdb]/10 text-[#5077bd] dark:text-blue-300">
                <flux:icon.flag class="size-7" />
            </span>
            <flux:text class="mb-4 max-w-sm">{{ __('No goals yet. Define one and the coach will tailor recommendations around it.') }}</flux:text>
        </flux:card>
    @endif
</div>
