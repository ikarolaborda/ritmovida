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
    }

    public function newGoal(): void
    {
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

<div class="space-y-6">
    <header class="flex items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Goals') }}</flux:heading>
            <flux:text>{{ __('Targets the coach will optimize for.') }}</flux:text>
        </div>
        <flux:button wire:cloak wire:click="newGoal" variant="primary" icon="plus">{{ __('Add goal') }}</flux:button>
    </header>

    @if ($showForm)
        <flux:card class="space-y-4">
            <flux:heading size="sm">{{ $editingId ? __('Edit goal') : __('Add goal') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="type" :label="__('Type')">
                    @foreach ($goalTypes as $goalType)
                        <flux:select.option value="{{ $goalType->value }}">{{ $goalType->label() }} ({{ $goalType->unit() }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="targetValue" :label="__('Target')" type="number" step="0.01" />
                <flux:select wire:model="period" :label="__('Period')">
                    @foreach ($goalPeriods as $goalPeriod)
                        <flux:select.option value="{{ $goalPeriod->value }}">{{ $goalPeriod->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="status" :label="__('Status')">
                    @foreach ($goalStatuses as $goalStatus)
                        <flux:select.option value="{{ $goalStatus->value }}">{{ $goalStatus->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="startsOn" :label="__('Start date')" type="date" />
                <flux:input wire:model="endsOn" :label="__('End date')" type="date" />
            </div>
            @error('type') <flux:text class="text-xs text-rose-500">{{ $message }}</flux:text> @enderror

            <div class="flex gap-2">
                <flux:button wire:click="save" variant="primary">{{ __('Save') }}</flux:button>
                <flux:button wire:click="$set('showForm', false)" variant="ghost">{{ __('Cancel') }}</flux:button>
            </div>
        </flux:card>
    @endif

    @if ($this->goals->isEmpty())
        <flux:card>
            <flux:text class="text-sm text-zinc-500">{{ __('No goals yet. Define one and the coach will tailor recommendations around it.') }}</flux:text>
        </flux:card>
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($this->goals as $goal)
                @php($p = $this->progress($goal))
                <flux:card class="space-y-3" wire:key="goal-{{ $goal->id }}">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <flux:heading size="sm">{{ $p['label'] }}</flux:heading>
                            <flux:text class="text-xs text-zinc-500">{{ $goal->period->label() }} · {{ $goal->status->label() }}</flux:text>
                        </div>
                        <div class="flex items-center gap-1">
                            @if ($p['achieved'])
                                <flux:badge size="sm" color="emerald">{{ __('Achieved') }}</flux:badge>
                            @endif
                            <flux:button wire:click="edit({{ $goal->id }})" variant="ghost" size="sm" icon="pencil-square" />
                            <flux:button wire:click="delete({{ $goal->id }})" wire:confirm="{{ __('Remove this goal?') }}" variant="ghost" size="sm" icon="trash" />
                        </div>
                    </div>

                    <div class="flex items-baseline justify-between">
                        <flux:text variant="strong" class="text-lg">
                            {{ $p['current_value'] !== null ? $p['current_value'] : '—' }} <span class="text-sm text-zinc-500">/ {{ $p['target_value'] }} {{ $p['unit'] }}</span>
                        </flux:text>
                        @if ($p['progress_percent'] !== null)
                            <flux:text class="text-sm text-zinc-500">{{ $p['progress_percent'] }}%</flux:text>
                        @elseif ($p['delta'] !== null)
                            <flux:text class="text-sm text-zinc-500">{{ $p['delta'] > 0 ? '+' : '' }}{{ $p['delta'] }} {{ $p['unit'] }}</flux:text>
                        @endif
                    </div>

                    @if ($p['progress_percent'] !== null)
                        <div class="h-2 w-full overflow-hidden rounded-sm bg-zinc-200 dark:bg-zinc-700">
                            <div class="h-full bg-rose-500" style="width: {{ $p['progress_percent'] }}%"></div>
                        </div>
                    @endif

                    @if ($p['as_of'])
                        <flux:text class="text-xs text-zinc-400">{{ __('As of :date', ['date' => $p['as_of']]) }}</flux:text>
                    @endif
                </flux:card>
            @endforeach
        </div>
    @endif
</div>
