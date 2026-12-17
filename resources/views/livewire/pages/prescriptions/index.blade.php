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
            $this->reset('file');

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

        if ($this->prescriptionId === $id) {
            $this->discard();
        }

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
    <header class="flex items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">{{ __('Prescriptions') }}</flux:heading>
            <flux:text>{{ __('Upload a prescription (e.g. an SNS Guia de Tratamento) and we extract the medications for you to review.') }}</flux:text>
        </div>
        <flux:button :href="route('medications.index')" wire:navigate icon="beaker">{{ __('Medications') }}</flux:button>
    </header>

    @if (session('status') && request()->isMethod('POST'))
        <flux:callout variant="success" role="status">{{ session('status') }}</flux:callout>
    @endif

    @if (! empty($items))
        <flux:card class="space-y-5">
            <div class="space-y-1">
                <flux:heading level="2" size="lg" class="rv-card-title">{{ __('Review extracted medications') }}</flux:heading>
                <flux:text>{{ __('Check and edit before importing. Nothing is saved until you confirm.') }}</flux:text>
            </div>

            <div class="divide-y divide-(--rv-hairline)">
                @foreach ($items as $index => $item)
                    <div class="grid items-end gap-3 py-5 first:pt-0 last:pb-0 sm:grid-cols-2 xl:grid-cols-[1.3fr_1.3fr_1fr_1fr_1fr_auto]" wire:key="item-{{ $prescriptionId }}-{{ $index }}">
                        <flux:input wire:model="items.{{ $index }}.name" :label="__('Name')" />
                        <flux:input wire:model="items.{{ $index }}.dci" :label="__('Active substance (DCI)')" />
                        <flux:input wire:model="items.{{ $index }}.dose" :label="__('Dose')" />
                        <flux:input wire:model="items.{{ $index }}.form" :label="__('Form')" />
                        <flux:input wire:model="items.{{ $index }}.posology" :label="__('Posology')" />
                        <flux:button wire:click="removeItem({{ $index }})" variant="ghost" icon="trash" class="justify-self-start" :aria-label="__('Delete')">
                            <span class="xl:hidden">{{ __('Delete') }}</span>
                        </flux:button>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap gap-3">
                <flux:button wire:click="confirm" wire:loading.attr="disabled" variant="primary">{{ __('Import medications') }}</flux:button>
                <flux:button wire:click="discard" variant="ghost">{{ __('Discard') }}</flux:button>
            </div>
        </flux:card>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-2">
        <flux:card class="space-y-4">
            <form wire:submit="parse" class="space-y-5">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                        <flux:icon.document-arrow-up class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <flux:heading level="2" size="lg" class="rv-card-title">{{ __('Prescription file (PDF or photo)') }}</flux:heading>
                        <flux:text class="mt-1 text-sm">{{ __('PDF, JPG or PNG up to 8 MB') }}</flux:text>
                    </div>
                </div>
                <div wire:key="file-picker-{{ $prescriptionId }}" class="rounded-2xl bg-(--rv-soft) p-3">
                    <flux:input type="file" class="max-sm:flex-col max-sm:items-start! max-sm:gap-2! [&_div]:max-w-full" wire:model="file" :aria-label="__('Prescription file (PDF or photo)')" accept=".pdf,.jpg,.jpeg,.png" />
                    <flux:error name="file" />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="parse,file" class="w-full sm:w-auto">
                        <span wire:loading.remove wire:target="parse,file">{{ __('Upload & parse') }}</span>
                        <span wire:loading wire:target="parse,file">{{ __('Reading…') }}</span>
                    </flux:button>
                    @unless ($this->aiAvailable)
                        <flux:text class="text-sm">{{ __('AI parsing disabled — no API key configured.') }}</flux:text>
                    @endunless
                </div>
            </form>

            @if ($parseError)
                <flux:callout variant="warning" role="alert">{{ $parseError }}</flux:callout>
            @endif
        </flux:card>

        <flux:card>
            <flux:heading level="2" size="lg">{{ __('Recent uploads') }}</flux:heading>
            <div class="mt-3 divide-y divide-(--rv-hairline)">
                @forelse ($this->prescriptions as $prescription)
                    <div wire:key="upload-{{ $prescription->id }}" class="flex items-center justify-between gap-3 py-4 last:pb-0">
                        <div class="min-w-0 space-y-2">
                            <h3 class="text-sm font-semibold wrap-anywhere">{{ $prescription->original_filename }}</h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:badge :color="$prescription->status === PrescriptionStatusEnum::Confirmed ? 'blue' : 'zinc'" size="sm">
                                    {{ $prescription->status->label() }}
                                </flux:badge>
                                <time datetime="{{ $prescription->created_at->toIso8601String() }}" class="text-xs text-(--rv-muted) tabular-nums">
                                    {{ $prescription->created_at->translatedFormat('j M Y, H:i') }}
                                </time>
                            </div>
                        </div>
                        <flux:button
                            wire:click="deletePrescription({{ $prescription->id }})"
                            wire:confirm="{{ __('Delete this upload? Medications you already imported from it are kept.') }}"
                            variant="ghost"
                            icon="trash"
                            :aria-label="__('Delete').' '.$prescription->original_filename"
                        />
                    </div>
                @empty
                    <div class="flex flex-col items-center gap-3 py-8 text-center">
                        <span class="grid size-12 place-items-center rounded-full bg-(--rv-soft) text-(--rv-blue)">
                            <flux:icon.document-text class="size-6" />
                        </span>
                        <flux:text>{{ __('No prescriptions uploaded yet.') }}</flux:text>
                    </div>
                @endforelse
            </div>
        </flux:card>
    </div>
</div>
