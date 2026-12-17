<?php

use App\Enums\MedicationCategoryEnum;
use App\Models\Medication;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $category = 'medication';

    public ?string $dci = null;

    public ?string $dose = null;

    public ?string $form = null;

    public ?string $posology = null;

    public ?string $started_on = null;

    public ?string $notes = null;

    public bool $active = true;

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_column(MedicationCategoryEnum::cases(), 'value'))],
            'dci' => ['nullable', 'string', 'max:255'],
            'dose' => ['nullable', 'string', 'max:255'],
            'form' => ['nullable', 'string', 'max:255'],
            'posology' => ['nullable', 'string', 'max:255'],
            'started_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ]);

        $medication = $this->editingId !== null
            ? Medication::query()->where('user_id', auth()->id())->findOrFail($this->editingId)
            : new Medication;

        $medication->forceFill(array_merge($data, [
            'user_id' => auth()->id(),
            'source' => $medication->source ?? 'manual',
        ]))->save();

        session()->flash('status', __('Medication saved.'));
        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $medication = Medication::query()->where('user_id', auth()->id())->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $medication->id;
        $this->name = $medication->name;
        $this->category = $medication->category->value;
        $this->dci = $medication->dci;
        $this->dose = $medication->dose;
        $this->form = $medication->form;
        $this->posology = $medication->posology;
        $this->started_on = optional($medication->started_on)->toDateString();
        $this->notes = $medication->notes;
        $this->active = $medication->active;
    }

    public function delete(int $id): void
    {
        Medication::query()->where('user_id', auth()->id())->findOrFail($id)->delete();

        session()->flash('status', __('Medication removed.'));

        if ($this->editingId === $id) {
            $this->resetForm();
        }
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'dci', 'dose', 'form', 'posology', 'started_on', 'notes']);
        $this->category = 'medication';
        $this->active = true;
    }

    /**
     * @return Collection<int, Medication>
     */
    public function medications(): Collection
    {
        return Medication::query()
            ->where('user_id', auth()->id())
            ->orderByDesc('active')
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    public function with(): array
    {
        return [
            'medications' => $this->medications(),
            'categories' => MedicationCategoryEnum::cases(),
        ];
    }
}; ?>

<div class="space-y-6" x-data="{ filter: 'all' }">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ __('Medications') }}</flux:heading>
            <flux:text>{{ __('Track medications, hormonal therapy, and supplements the coach should account for.') }}</flux:text>
        </div>
        <flux:button :href="route('prescriptions.index')" icon="document-arrow-up" wire:navigate>
            {{ __('Prescriptions') }}
        </flux:button>
    </header>

    @if (session('status') && request()->isMethod('POST'))
        <flux:callout variant="success" role="status">{{ session('status') }}</flux:callout>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <flux:card class="min-w-0">
            <form wire:submit="save" x-ref="medicationForm" class="scroll-mt-24 space-y-5">
                <flux:heading size="lg" level="2" class="rv-card-title">
                    {{ $editingId ? __('Edit medication') : __('Add medication') }}
                </flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="name" :label="__('Name')" required />
                    <flux:select wire:model="category" :label="__('Category')">
                        @foreach ($categories as $category)
                            <flux:select.option value="{{ $category->value }}">{{ $category->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="dci" :label="__('Active substance (DCI)')" />
                    <flux:input wire:model="dose" :label="__('Dose')" :placeholder="__('e.g. 500 mg')" />
                    <flux:input wire:model="form" :label="__('Form')" :placeholder="__('e.g. tablet, injection')" />
                    <flux:input wire:model="posology" :label="__('Posology')" :placeholder="__('e.g. 1x/day')" />
                    <flux:input wire:model="started_on" :label="__('Start date')" type="date" />
                    <div class="flex items-center sm:pt-6">
                        <flux:checkbox wire:model="active" :label="__('Active')" />
                    </div>
                </div>

                <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />

                <div class="flex flex-wrap gap-3">
                    <flux:button variant="primary" type="submit" class="grow sm:grow-0">{{ __('Save') }}</flux:button>
                    @if ($editingId)
                        <flux:button variant="ghost" wire:click="resetForm">{{ __('Cancel') }}</flux:button>
                    @endif
                </div>
            </form>
        </flux:card>

        <flux:card class="min-w-0 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Your medications') }}</flux:heading>
                <span class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-medium tabular-nums dark:bg-zinc-800">{{ $medications->count() }}</span>
            </div>
            @if ($medications->isEmpty())
                <div class="flex flex-col items-center gap-3 py-9 text-center">
                    <div class="grid size-14 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                        <flux:icon.beaker class="size-7" />
                    </div>
                    <flux:text class="max-w-64">{{ __('No medications yet. Add one so the coach can account for it.') }}</flux:text>
                </div>
            @else
                <div role="group" aria-label="{{ __('Status') }}" class="rv-segments">
                    @foreach (['all' => __('All'), 'active' => __('Active'), 'inactive' => __('Inactive')] as $value => $label)
                        <button
                            type="button"
                            x-on:click="filter = '{{ $value }}'"
                            x-bind:aria-pressed="filter === '{{ $value }}'"
                            class="min-h-9"
                        >{{ $label }}</button>
                    @endforeach
                </div>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($medications as $medication)
                        <li
                            wire:key="medication-{{ $medication->id }}"
                            x-show="filter === 'all' || filter === '{{ $medication->active ? 'active' : 'inactive' }}'"
                            class="space-y-3 py-4 first:pt-1 last:pb-0"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="truncate font-semibold" title="{{ $medication->name }}">{{ $medication->name }}</h3>
                                    <flux:text class="text-sm">{{ $medication->category->label() }}</flux:text>
                                </div>
                                <flux:badge :color="$medication->active ? 'blue' : 'zinc'" size="sm">
                                    {{ $medication->active ? __('Active') : __('Inactive') }}
                                </flux:badge>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Dose') }}</dt>
                                    <dd class="wrap-anywhere">{{ $medication->dose ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Posology') }}</dt>
                                    <dd class="wrap-anywhere">{{ $medication->posology ?: '—' }}</dd>
                                </div>
                            </dl>
                            <div class="flex flex-wrap gap-2">
                                <flux:button wire:click="edit({{ $medication->id }})" x-on:click="$refs.medicationForm.scrollIntoView({ block: 'start' })" size="sm" icon="pencil-square">{{ __('Edit') }}</flux:button>
                                <flux:button wire:click="delete({{ $medication->id }})" wire:confirm="{{ __('Remove this medication?') }}" variant="ghost" size="sm" icon="trash">{{ __('Delete') }}</flux:button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($medications->pluck('active')->unique()->count() === 1)
                    <div x-cloak x-show="filter === '{{ $medications->first()->active ? 'inactive' : 'active' }}'" class="pb-5 text-center">
                        <flux:text>{{ __('No medications match this filter.') }}</flux:text>
                    </div>
                @endif
            @endif
        </flux:card>
    </div>
</div>
