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

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Medications') }}</flux:heading>
        <flux:text>{{ __('Track medications, hormonal therapy, and supplements the coach should account for.') }}</flux:text>
    </header>

    <flux:card>
        <flux:heading size="sm">{{ $editingId ? __('Edit medication') : __('Add medication') }}</flux:heading>

        <form wire:submit="save" class="mt-4 space-y-5">
            <div class="grid gap-5 sm:grid-cols-2">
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
                <flux:field variant="inline">
                    <flux:checkbox wire:model="active" />
                    <flux:label>{{ __('Active') }}</flux:label>
                </flux:field>
            </div>

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />

            <div class="flex gap-3">
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                @if ($editingId)
                    <flux:button variant="ghost" wire:click="resetForm" type="button">{{ __('Cancel') }}</flux:button>
                @endif
            </div>
        </form>
    </flux:card>

    @if ($medications->isEmpty())
        <flux:card>
            <flux:text class="text-sm text-zinc-500">{{ __('No medications yet. Add one so the coach can account for it.') }}</flux:text>
        </flux:card>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Category') }}</flux:table.column>
                <flux:table.column>{{ __('Dose') }}</flux:table.column>
                <flux:table.column>{{ __('Posology') }}</flux:table.column>
                <flux:table.column>{{ __('Active') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($medications as $medication)
                    <flux:table.row :key="$medication->id">
                        <flux:table.cell variant="strong">
                            <span class="block max-w-[14rem] truncate sm:max-w-xs" title="{{ $medication->name }}">{{ $medication->name }}</span>
                        </flux:table.cell>
                        <flux:table.cell>{{ $medication->category->label() }}</flux:table.cell>
                        <flux:table.cell>{{ $medication->dose ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $medication->posology ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge :color="$medication->active ? 'emerald' : 'zinc'" size="sm">
                                {{ $medication->active ? __('Active') : __('Inactive') }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="text-right">
                            <flux:button wire:click="edit({{ $medication->id }})" variant="ghost" size="sm" icon="pencil-square">{{ __('Edit') }}</flux:button>
                            <flux:button wire:click="delete({{ $medication->id }})" wire:confirm="{{ __('Remove this medication?') }}" variant="ghost" size="sm" icon="trash">{{ __('Delete') }}</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
