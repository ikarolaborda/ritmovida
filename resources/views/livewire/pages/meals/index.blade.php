<?php

use App\Actions\Meals\EstimateMealFromLabel;
use App\Actions\Meals\EstimateMealFromText;
use App\Actions\Meals\LogMeal;
use App\Enums\AiFeatureEnum;
use App\Enums\MealTypeEnum;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Ai\QuotaDecision;
use App\Models\Meal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public $labelImage = null;
    public string $type = 'breakfast';

    public string $loggedAt = '';

    public string $description = '';

    public ?string $notes = null;

    /** @var array<int, array<string, mixed>> */
    public array $items = [];

    public ?string $estimateError = null;

    public function mount(): void
    {
        $this->loggedAt = now()->format('Y-m-d\TH:i');
    }

    #[Computed]
    public function aiAvailable(): bool
    {
        return filled(config('prism.providers.openai.api_key'));
    }

    public function estimate(): void
    {
        $this->validate(['description' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->estimateError = null;

        if (! $this->aiAvailable) {
            $this->estimateError = __('AI estimation is unavailable (no API key configured). Add items manually.');

            return;
        }

        $quota = app(EnsureAiQuota::class);

        if ($quota->evaluate(auth()->user(), AiFeatureEnum::MealEstimate)->shouldBlock()) {
            $this->estimateError = __('You\'ve reached your free AI limit for this month. Upgrade to Pro for unlimited AI.');

            return;
        }

        try {
            $estimated = app(EstimateMealFromText::class)->execute($this->description);

            if ($estimated === []) {
                $this->estimateError = __('Could not estimate any foods. Try rephrasing or add them manually.');

                return;
            }

            $this->items = array_merge($this->items, $estimated);
            $quota->recordInput(auth()->user(), AiFeatureEnum::MealEstimate, $this->description);
        } catch (\Throwable $exception) {
            $this->estimateError = __('Could not estimate this meal.');

            Log::warning('meal.estimate_failed', [
                'user_id' => auth()->id(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * OCR a Nutrition Facts photo into reviewable per-100g items, appended to
     * the same list the text estimate fills. Mirrors estimate()'s guard order;
     * the photo is never persisted (Livewire's temp upload is discarded).
     */
    public function scanLabel(): void
    {
        $this->validate(['labelImage' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240']]);
        $this->estimateError = null;

        if (! $this->aiAvailable) {
            $this->estimateError = __('AI estimation is unavailable (no API key configured). Add items manually.');

            return;
        }

        $quota = app(EnsureAiQuota::class);

        if ($quota->evaluate(auth()->user(), AiFeatureEnum::MealEstimate)->shouldBlock()) {
            $this->estimateError = __('You\'ve reached your free AI limit for this month. Upgrade to Pro for unlimited AI.');

            return;
        }

        try {
            $path = $this->labelImage->getRealPath();
            $extracted = app(EstimateMealFromLabel::class)->execute($path, $this->labelImage->getMimeType());

            if ($extracted === []) {
                $this->estimateError = __('Could not read the nutrition label. Try a sharper photo or add items manually.');

                return;
            }

            $this->items = array_merge($this->items, $extracted);
            $quota->recordInput(auth()->user(), AiFeatureEnum::MealEstimate, 'meal-label:'.hash_file('sha1', $path));
        } catch (\Throwable $exception) {
            $this->estimateError = __('Could not read this nutrition label.');

            Log::warning('meal.label_scan_failed', [
                'user_id' => auth()->id(),
                'error' => $exception->getMessage(),
            ]);
        } finally {
            $this->reset('labelImage');
        }
    }

    public function addItem(): void
    {
        $this->items[] = [
            'name' => '',
            'grams' => 100,
            'kcal_per_100g' => 0,
            'protein_g_per_100g' => 0,
            'carbs_g_per_100g' => 0,
            'fat_g_per_100g' => 0,
            'fiber_g_per_100g' => 0,
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(): void
    {
        $data = $this->validate([
            'type' => ['required', Rule::in(array_column(MealTypeEnum::cases(), 'value'))],
            'loggedAt' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.grams' => ['required', 'numeric', 'min:0', 'max:5000'],
            'items.*.kcal_per_100g' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);

        app(LogMeal::class)->execute(
            user: auth()->user(),
            type: $data['type'],
            loggedAt: $data['loggedAt'],
            notes: $data['notes'] ?? null,
            items: $this->items,
        );

        session()->flash('status', __('Meal logged.'));
        $this->reset(['description', 'notes', 'items', 'estimateError']);
        $this->loggedAt = now()->format('Y-m-d\TH:i');
    }

    public function deleteMeal(int $id): void
    {
        Meal::query()->where('user_id', auth()->id())->findOrFail($id)->delete();

        session()->flash('status', __('Meal removed.'));
    }

    public function itemCalories(array $item): int
    {
        return (int) round(((float) ($item['grams'] ?? 0)) / 100.0 * ((float) ($item['kcal_per_100g'] ?? 0)));
    }

    /**
     * The viewer's current AI quota for the estimations pool, for the usage meter under the button.
     */
    #[Computed]
    public function aiQuota(): QuotaDecision
    {
        return app(EnsureAiQuota::class)->evaluate(auth()->user(), AiFeatureEnum::MealEstimate);
    }

    /**
     * @return Collection<int, Meal>
     */
    #[Computed]
    public function todaysMeals(): Collection
    {
        return Meal::query()
            ->where('user_id', auth()->id())
            ->whereDate('logged_at', today())
            ->with('items.food')
            ->orderBy('logged_at')
            ->get();
    }

    /**
     * @return array{kcal: int, protein: float, carbs: float, fat: float}
     */
    #[Computed]
    public function todayTotals(): array
    {
        $totals = ['kcal' => 0.0, 'protein' => 0.0, 'carbs' => 0.0, 'fat' => 0.0];

        foreach ($this->todaysMeals as $meal) {
            foreach ($meal->items as $item) {
                if ($item->food === null) {
                    continue;
                }

                $factor = (float) $item->grams / 100.0;
                $totals['kcal'] += (int) $item->food->kcal_per_100g * $factor;
                $totals['protein'] += (float) $item->food->protein_g_per_100g * $factor;
                $totals['carbs'] += (float) $item->food->carbs_g_per_100g * $factor;
                $totals['fat'] += (float) $item->food->fat_g_per_100g * $factor;
            }
        }

        return [
            'kcal' => (int) round($totals['kcal']),
            'protein' => round($totals['protein'], 1),
            'carbs' => round($totals['carbs'], 1),
            'fat' => round($totals['fat'], 1),
        ];
    }

    public function with(): array
    {
        return [
            'targetKcal' => auth()->user()->profile?->target_calories_kcal,
            'mealTypes' => MealTypeEnum::cases(),
        ];
    }
}; ?>

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Meals') }}</flux:heading>
        <flux:text>{{ __('Log meals and track macros. Describe a meal and the coach estimates the calories.') }}</flux:text>
    </header>

    <div class="grid gap-4 sm:grid-cols-4">
        <flux:card>
            <flux:subheading>{{ __("Today's kcal") }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">
                {{ number_format($this->todayTotals['kcal']) }}@if ($targetKcal) <span class="text-sm text-zinc-500">/ {{ number_format($targetKcal) }}</span>@endif
            </flux:heading>
        </flux:card>
        <flux:card>
            <flux:subheading>{{ __('Protein') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $this->todayTotals['protein'] }} g</flux:heading>
        </flux:card>
        <flux:card>
            <flux:subheading>{{ __('Carbs') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $this->todayTotals['carbs'] }} g</flux:heading>
        </flux:card>
        <flux:card>
            <flux:subheading>{{ __('Fat') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $this->todayTotals['fat'] }} g</flux:heading>
        </flux:card>
    </div>

    <flux:card class="space-y-5">
        <flux:heading size="sm">{{ __('Log a meal') }}</flux:heading>

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:select wire:model="type" :label="__('Meal')">
                @foreach ($mealTypes as $mealType)
                    <flux:select.option value="{{ $mealType->value }}">{{ __(ucfirst($mealType->value)) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="loggedAt" :label="__('When')" type="datetime-local" />
        </div>

        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:textarea wire:model="description" :label="__('Describe what you ate (optional)')" :placeholder="__('e.g. 2 scrambled eggs, a slice of wholegrain toast with butter, black coffee')" rows="2" />
            <div class="mt-2 flex items-center gap-3">
                <flux:button wire:click="estimate" wire:loading.attr="disabled" wire:target="estimate" variant="filled" size="sm" icon="sparkles">
                    <span wire:loading.remove wire:target="estimate">{{ __('Estimate with AI') }}</span>
                    <span wire:loading wire:target="estimate">{{ __('Estimating…') }}</span>
                </flux:button>
                <flux:button wire:click="addItem" variant="ghost" size="sm" icon="plus" type="button">{{ __('Add item') }}</flux:button>
                @unless ($this->aiAvailable)
                    <flux:text class="text-xs text-zinc-500">{{ __('AI estimation disabled — no API key.') }}</flux:text>
                @endunless
            </div>
            <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="estimations" />
            @if ($estimateError)
                <flux:callout variant="warning" class="mt-3">{{ $estimateError }}</flux:callout>
            @endif
        </div>

        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:text class="text-sm font-medium">{{ __('Scan a nutrition label') }}</flux:text>
            <flux:text class="mt-1 text-xs text-zinc-500">{{ __('Photograph a package\'s nutrition facts and the coach reads the exact per-100g values.') }}</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                {{-- capture=environment opens the rear camera directly on phones. --}}
                <input type="file" wire:model="labelImage" accept="image/jpeg,image/png,image/webp" capture="environment"
                    class="text-sm file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 file:text-sm dark:file:bg-zinc-700 dark:file:text-zinc-100" />
                <flux:button wire:click="scanLabel" wire:loading.attr="disabled" wire:target="scanLabel,labelImage" variant="filled" size="sm" icon="camera">
                    <span wire:loading.remove wire:target="scanLabel">{{ __('Read label') }}</span>
                    <span wire:loading wire:target="scanLabel">{{ __('Reading…') }}</span>
                </flux:button>
                <flux:text wire:loading wire:target="labelImage" class="text-xs text-zinc-500">{{ __('Uploading…') }}</flux:text>
            </div>
            @error('labelImage') <flux:text class="mt-1 text-xs text-rose-500">{{ $message }}</flux:text> @enderror
        </div>

        @if (! empty($items))
            <div class="space-y-3">
                @foreach ($items as $index => $item)
                    <div class="grid items-end gap-2 rounded-lg border border-zinc-200 p-3 sm:grid-cols-12 dark:border-zinc-700" wire:key="meal-item-{{ $index }}">
                        <flux:input wire:model="items.{{ $index }}.name" :label="__('Food')" class="sm:col-span-4" />
                        <flux:input wire:model.live="items.{{ $index }}.grams" :label="__('Grams')" type="number" class="sm:col-span-2" />
                        <flux:input wire:model.live="items.{{ $index }}.kcal_per_100g" :label="__('kcal/100g')" type="number" class="sm:col-span-2" />
                        <flux:input wire:model="items.{{ $index }}.protein_g_per_100g" :label="__('P/100g')" type="number" class="sm:col-span-1" />
                        <flux:input wire:model="items.{{ $index }}.carbs_g_per_100g" :label="__('C/100g')" type="number" class="sm:col-span-1" />
                        <div class="flex items-center justify-between gap-2 sm:col-span-2">
                            <flux:text class="text-sm text-zinc-500">{{ $this->itemCalories($item) }} kcal</flux:text>
                            <flux:button wire:click="removeItem({{ $index }})" variant="ghost" size="sm" icon="trash" type="button" />
                        </div>
                    </div>
                @endforeach
            </div>

            <flux:input wire:model="notes" :label="__('Notes')" />

            <flux:button wire:click="save" variant="primary">{{ __('Log meal') }}</flux:button>
            @error('items') <flux:text class="text-xs text-rose-500">{{ $message }}</flux:text> @enderror
        @endif
    </flux:card>

    <flux:card>
        <flux:heading size="sm">{{ __("Today's meals") }}</flux:heading>

        @if ($this->todaysMeals->isEmpty())
            <flux:text class="mt-2 text-sm text-zinc-500">{{ __('Nothing logged today yet.') }}</flux:text>
        @else
            <div class="mt-3 space-y-3">
                @foreach ($this->todaysMeals as $meal)
                    <div class="flex items-start justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="meal-{{ $meal->id }}">
                        <div>
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" color="rose">{{ __(ucfirst($meal->type->value)) }}</flux:badge>
                                <flux:text class="text-xs text-zinc-500">{{ $meal->logged_at->format('H:i') }}</flux:text>
                            </div>
                            <flux:text class="mt-1 text-sm">
                                {{ $meal->items->map(fn ($i) => $i->food?->name)->filter()->implode(', ') ?: '—' }}
                            </flux:text>
                        </div>
                        <div class="flex items-center gap-2">
                            <flux:text variant="strong">{{ $meal->totalCalories() }} kcal</flux:text>
                            <flux:button wire:click="deleteMeal({{ $meal->id }})" wire:confirm="{{ __('Remove this meal?') }}" variant="ghost" size="sm" icon="trash" />
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
