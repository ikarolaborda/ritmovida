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

        if (request()->boolean('add')) {
            $this->addItem();
        }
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

            $this->appendItems($estimated);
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

            $this->appendItems($extracted);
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

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function appendItems(array $items): void
    {
        $this->items = $this->items === [$this->emptyItem()] ? $items : array_merge($this->items, $items);
    }

    public function addItem(): void
    {
        $this->items[] = $this->emptyItem();
    }

    private function emptyItem(): array
    {
        return [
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
            'items.*.protein_g_per_100g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.carbs_g_per_100g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.fat_g_per_100g' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.fiber_g_per_100g' => ['nullable', 'numeric', 'min:0', 'max:100'],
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

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    <header>
        <flux:heading size="xl" level="1">{{ __('Meals') }}</flux:heading>
        <flux:text>{{ __('Log meals and track macros. Describe a meal and the coach estimates the calories.') }}</flux:text>
    </header>

    <flux:card>
        <div class="grid gap-5 sm:grid-cols-[1fr_2fr] sm:items-center">
            <div>
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __("Today's kcal") }}</flux:heading>
                <div class="mt-1 flex flex-wrap items-baseline gap-2 tabular-nums">
                    <span class="text-3xl font-semibold tracking-tight">{{ MetricFormatter::number($this->todayTotals['kcal']) }}</span>
                    @if ($targetKcal)
                        <span class="text-sm text-zinc-500 dark:text-zinc-400">/ {{ MetricFormatter::number($targetKcal) }}</span>
                    @endif
                </div>
                @if ($targetKcal > 0)
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                        <div class="h-full rounded-full bg-[#638cdb]" style="width: {{ min(100, 100 * $this->todayTotals['kcal'] / $targetKcal) }}%"></div>
                    </div>
                @endif
            </div>
            <dl class="grid grid-cols-[1fr_auto_0.75fr] gap-x-2 sm:grid-cols-3 border-zinc-100 max-sm:border-t max-sm:pt-4 sm:border-l sm:pl-6 dark:border-zinc-800">
                @foreach (['protein' => __('Protein'), 'carbs' => __('Carbs'), 'fat' => __('Fat')] as $key => $label)
                    <div>
                        <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                        <dd class="mt-1 text-lg font-medium tabular-nums sm:text-xl">{{ MetricFormatter::number($this->todayTotals[$key]) }} <span class="text-sm text-zinc-500 dark:text-zinc-400">g</span></dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </flux:card>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(18rem,1fr)]">
        <flux:card class="min-w-0 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Log a meal') }}</flux:heading>
                <flux:button wire:cloak wire:click="addItem" variant="primary" icon="plus" type="button">{{ __('Add item') }}</flux:button>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="type" :label="__('Meal')">
                    @foreach ($mealTypes as $mealType)
                        <flux:select.option value="{{ $mealType->value }}">{{ __(ucfirst($mealType->value)) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="loggedAt" :label="__('When')" type="datetime-local" />
            </div>

            @if (! empty($items))
                <form wire:submit="save" class="space-y-4">
                    @foreach ($items as $index => $item)
                        <div class="space-y-3 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/65" wire:key="meal-item-{{ $index }}">
                            <div class="flex items-end gap-2">
                                <div class="min-w-0 flex-1">
                                    <flux:input wire:model="items.{{ $index }}.name" :label="__('Food')" required />
                                </div>
                                <flux:button wire:click="removeItem({{ $index }})" variant="ghost" icon="trash" type="button" :aria-label="__('Delete').' · '.__('Food').' '.($index + 1)" />
                            </div>
                            <div class="grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
                                <flux:input wire:model.live="items.{{ $index }}.grams" :label="__('Grams')" type="number" min="0" step="any" required />
                                <flux:input wire:model.live="items.{{ $index }}.kcal_per_100g" :label="__('kcal/100g')" type="number" min="0" step="any" required />
                                <flux:input wire:model="items.{{ $index }}.protein_g_per_100g" :label="__('Protein/100 g')" type="number" min="0" step="any" />
                                <flux:input wire:model="items.{{ $index }}.carbs_g_per_100g" :label="__('Carbs/100 g')" type="number" min="0" step="any" />
                                <flux:input wire:model="items.{{ $index }}.fat_g_per_100g" :label="__('Fat/100 g')" type="number" min="0" step="any" />
                                <flux:input wire:model="items.{{ $index }}.fiber_g_per_100g" :label="__('Fiber/100 g')" type="number" min="0" step="any" />
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-1 text-sm">
                                <flux:text>{{ __('Calories') }}</flux:text>
                                <span class="font-medium tabular-nums" aria-live="polite">{{ MetricFormatter::number($this->itemCalories($item)) }} kcal</span>
                            </div>
                        </div>
                    @endforeach
                    <flux:input wire:model="notes" :label="__('Notes')" />
                    @error('items') <flux:text class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</flux:text> @enderror
                    <flux:button type="submit" variant="primary">{{ __('Log meal') }}</flux:button>
                </form>
            @endif

            <div class="border-t border-zinc-100 pt-5 dark:border-zinc-800">
                <flux:textarea wire:model="description" :label="__('Describe what you ate (optional)')" :placeholder="__('e.g. 2 scrambled eggs, a slice of wholegrain toast with butter, black coffee')" rows="2" />
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <flux:button wire:click="estimate" wire:loading.attr="disabled" wire:target="estimate" :disabled="! $this->aiAvailable" variant="filled" icon="sparkles">
                        <span wire:loading.remove wire:target="estimate">{{ __('Estimate with AI') }}</span>
                        <span wire:loading wire:target="estimate">{{ __('Estimating…') }}</span>
                    </flux:button>
                    @unless ($this->aiAvailable)
                        <flux:text class="text-xs">{{ __('AI estimation disabled — no API key.') }}</flux:text>
                    @endunless
                </div>
                <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="estimations" />
                @if ($estimateError)
                    <flux:callout variant="warning" class="mt-3">{{ $estimateError }}</flux:callout>
                @endif
            </div>

            <div class="min-w-0 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                <flux:heading level="3">{{ __('Scan a nutrition label') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Photograph a package\'s nutrition facts and the coach reads the exact per-100g values.') }}</flux:text>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <label class="flex min-w-0 max-w-full cursor-pointer items-center has-disabled:cursor-not-allowed has-disabled:opacity-50 gap-2 rounded-full bg-zinc-100 px-4 py-2.5 text-sm font-medium focus-within:ring-2 focus-within:ring-blue-500 dark:bg-zinc-800">
                        <flux:icon.camera class="size-4 shrink-0" />
                        <span class="truncate">{{ $labelImage instanceof \Illuminate\Http\UploadedFile ? $labelImage->getClientOriginalName() : __('Choose a photo') }}</span>
                        <input type="file" wire:model="labelImage" accept="image/jpeg,image/png,image/webp" capture="environment"
                            aria-label="{{ __('Choose a photo') }}" class="sr-only" @disabled(! $this->aiAvailable) />
                    </label>
                    <flux:button wire:click="scanLabel" wire:loading.attr="disabled" wire:target="scanLabel,labelImage" :disabled="! $this->aiAvailable || ! $labelImage" variant="filled">
                        <span wire:loading.remove wire:target="scanLabel">{{ __('Read label') }}</span>
                        <span wire:loading wire:target="scanLabel">{{ __('Reading…') }}</span>
                    </flux:button>
                    <flux:text wire:loading wire:target="labelImage" class="text-xs">{{ __('Uploading…') }}</flux:text>
                </div>
                @error('labelImage') <flux:text class="mt-1 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</flux:text> @enderror
            </div>
        </flux:card>

        <flux:card class="min-w-0">
            <flux:heading size="lg" level="2">{{ __("Today's meals") }}</flux:heading>
            @if ($this->todaysMeals->isEmpty())
                <div class="flex flex-col items-center gap-3 py-6 text-center">
                    <span class="grid size-12 place-items-center rounded-full bg-[#638cdb]/10 text-[#5077bd] dark:text-blue-300">
                        <flux:icon.cake class="size-6" />
                    </span>
                    <flux:text>{{ __('Nothing logged today yet.') }}</flux:text>
                </div>
            @else
                <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->todaysMeals as $meal)
                        <li class="py-3 last:pb-0" wire:key="meal-{{ $meal->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium dark:bg-zinc-800">{{ __(ucfirst($meal->type->value)) }}</span>
                                    <flux:text class="text-xs tabular-nums">{{ $meal->logged_at->format('H:i') }}</flux:text>
                                </div>
                                <div class="flex items-center gap-1">
                                    <span class="text-sm font-medium tabular-nums">{{ MetricFormatter::number($meal->totalCalories()) }} kcal</span>
                                    <flux:button wire:click="deleteMeal({{ $meal->id }})" wire:confirm="{{ __('Remove this meal?') }}" variant="ghost" icon="trash" :aria-label="__('Delete').' · '.__(ucfirst($meal->type->value)).' '.$meal->logged_at->format('H:i')" />
                                </div>
                            </div>
                            <flux:text class="mt-1 wrap-anywhere">
                                {{ $meal->items->map(fn ($i) => $i->food?->name)->filter()->implode(', ') ?: '—' }}
                            </flux:text>
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>
    </div>
</div>
