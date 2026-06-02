<?php

use App\Actions\Prescriptions\ParsePrescriptionMedications;
use App\Enums\PrescriptionStatusEnum;
use App\Models\Medication;
use App\Models\Prescription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public $file;

    public ?int $prescriptionId = null;

    /** @var array<int, array{name: string, dci: string, dose: string, form: string, posology: string}> */
    public array $items = [];

    public ?string $parseError = null;

    #[Computed]
    public function aiAvailable(): bool
    {
        return filled(config('prism.providers.openai.api_key'));
    }

    public function parse(): void
    {
        $this->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:8192'],
        ]);

        $this->reset(['items', 'parseError']);

        $originalName = $this->file->getClientOriginalName();

        if (Prescription::query()->unprocessedDuplicateToday(auth()->id(), $originalName)->exists()) {
            $this->parseError = __('You already uploaded this file today and it hasn\'t been imported yet. Delete the previous upload or finish reviewing it before uploading again.');
            $this->reset('file');

            return;
        }

        $extension = $this->file->getClientOriginalExtension();
        $path = $this->file->storeAs(
            'prescriptions/'.auth()->id(),
            (string) Str::uuid().'.'.$extension,
            'local',
        );

        $prescription = Prescription::query()->create([
            'user_id' => auth()->id(),
            'original_filename' => $originalName,
            'path' => $path,
            'mime' => $this->file->getMimeType(),
            'status' => PrescriptionStatusEnum::Pending->value,
        ]);

        $this->prescriptionId = $prescription->id;

        if (! $this->aiAvailable) {
            $this->parseError = __('AI parsing is unavailable (no API key configured). You can still add medications manually.');
            $prescription->update(['status' => PrescriptionStatusEnum::Failed->value, 'error' => 'no_api_key']);

            return;
        }

        try {
            $items = app(ParsePrescriptionMedications::class)->execute(
                Storage::disk('local')->path($path),
                $prescription->mime,
            );

            $this->items = $items;
            $prescription->update([
                'status' => PrescriptionStatusEnum::Parsed->value,
                'parsed_json' => $items,
            ]);

            if ($items === []) {
                $this->parseError = __('No medications could be read from this file. Try a clearer scan or add them manually.');
            }
        } catch (\Throwable $exception) {
            $this->parseError = __('Could not parse this prescription.');
            $prescription->update([
                'status' => PrescriptionStatusEnum::Failed->value,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);

            Log::warning('prescription.parse_failed', [
                'user_id' => auth()->id(),
                'prescription_id' => $prescription->id,
                'error' => $exception->getMessage(),
            ]);
        } finally {
            $this->reset('file');
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function confirm(): void
    {
        $imported = 0;

        foreach ($this->items as $item) {
            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            Medication::query()->create([
                'user_id' => auth()->id(),
                'name' => $name,
                'category' => 'medication',
                'dci' => $item['dci'] ?: null,
                'dose' => $item['dose'] ?: null,
                'form' => $item['form'] ?: null,
                'posology' => $item['posology'] ?: null,
                'active' => true,
                'source' => 'prescription',
            ]);

            $imported++;
        }

        if ($this->prescriptionId !== null) {
            Prescription::query()
                ->where('user_id', auth()->id())
                ->whereKey($this->prescriptionId)
                ->update(['status' => PrescriptionStatusEnum::Confirmed->value]);
        }

        session()->flash('status', __(':count medication(s) imported.', ['count' => $imported]));
        $this->reset(['items', 'prescriptionId', 'parseError']);
    }

    public function discard(): void
    {
        $this->reset(['items', 'prescriptionId', 'parseError', 'file']);
    }

    /**
     * Remove an upload record. Owner-scoped; only the prescription row is deleted — medications
     * already imported from it stay, since they are independent rows created at confirm time.
     */
    public function deletePrescription(int $id): void
    {
        Prescription::query()
            ->where('user_id', auth()->id())
            ->whereKey($id)
            ->delete();

        unset($this->prescriptions);
    }

    /**
     * @return Collection<int, Prescription>
     */
    #[Computed]
    public function prescriptions(): Collection
    {
        return Prescription::query()
            ->where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Prescriptions') }}</flux:heading>
        <flux:text>{{ __('Upload a prescription (e.g. an SNS Guia de Tratamento) and we extract the medications for you to review.') }}</flux:text>
    </header>

    <flux:card class="space-y-4">
        <form wire:submit="parse" class="space-y-4">
            <flux:input type="file" wire:model="file" :label="__('Prescription file (PDF or photo)')" accept=".pdf,.jpg,.jpeg,.png" />
            <div class="flex items-center gap-3">
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="parse,file">
                    <span wire:loading.remove wire:target="parse,file">{{ __('Upload & parse') }}</span>
                    <span wire:loading wire:target="parse,file">{{ __('Reading…') }}</span>
                </flux:button>
                @unless ($this->aiAvailable)
                    <flux:text class="text-xs text-zinc-500">{{ __('AI parsing disabled — no API key configured.') }}</flux:text>
                @endunless
            </div>
        </form>

        @if ($parseError)
            <flux:callout variant="warning">{{ $parseError }}</flux:callout>
        @endif
    </flux:card>

    @if (! empty($items))
        <flux:card class="space-y-4">
            <div>
                <flux:heading size="sm">{{ __('Review extracted medications') }}</flux:heading>
                <flux:text class="text-sm text-zinc-500">{{ __('Check and edit before importing. Nothing is saved until you confirm.') }}</flux:text>
            </div>

            <div class="space-y-4">
                @foreach ($items as $index => $item)
                    <div class="grid gap-3 rounded-lg border border-zinc-200 p-3 sm:grid-cols-5 dark:border-zinc-700" wire:key="item-{{ $index }}">
                        <flux:input wire:model="items.{{ $index }}.name" :label="__('Name')" />
                        <flux:input wire:model="items.{{ $index }}.dci" :label="__('Active substance (DCI)')" />
                        <flux:input wire:model="items.{{ $index }}.dose" :label="__('Dose')" />
                        <flux:input wire:model="items.{{ $index }}.form" :label="__('Form')" />
                        <div class="flex items-end gap-2">
                            <flux:input wire:model="items.{{ $index }}.posology" :label="__('Posology')" class="flex-1" />
                            <flux:button wire:click="removeItem({{ $index }})" variant="ghost" size="sm" icon="trash" type="button" />
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex gap-3">
                <flux:button wire:click="confirm" variant="primary">{{ __('Import medications') }}</flux:button>
                <flux:button wire:click="discard" variant="ghost">{{ __('Discard') }}</flux:button>
            </div>
        </flux:card>
    @endif

    @if ($this->prescriptions->isNotEmpty())
        <flux:card>
            <flux:heading size="sm">{{ __('Recent uploads') }}</flux:heading>
            <flux:table class="mt-3">
                <flux:table.columns>
                    <flux:table.column>{{ __('File') }}</flux:table.column>
                    <flux:table.column>{{ __('Uploaded') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->prescriptions as $prescription)
                        <flux:table.row :key="$prescription->id">
                            <flux:table.cell>{{ $prescription->original_filename }}</flux:table.cell>
                            <flux:table.cell>{{ $prescription->created_at->format('M j, Y H:i') }}</flux:table.cell>
                            <flux:table.cell>{{ $prescription->status->label() }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:button
                                    wire:click="deletePrescription({{ $prescription->id }})"
                                    wire:confirm="{{ __('Delete this upload? Medications you already imported from it are kept.') }}"
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif
</div>
