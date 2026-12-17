<?php

use App\Actions\Workouts\LogWorkout;
use App\Actions\Workouts\SuggestWorkout;
use App\Enums\AiFeatureEnum;
use App\Models\Exercise;
use App\Models\Workout;
use App\Services\Ai\EnsureAiQuota;
use App\Services\Ai\QuotaDecision;
use App\Services\Health\WorkoutCalorieCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public string $startedAt = '';

    public ?int $perceivedExertion = null;

    public ?string $notes = null;

    public string $focus = '';

    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    public ?string $suggestError = null;

    public function mount(): void
    {
        $this->startedAt = now()->format('Y-m-d\TH:i');

        if (request()->boolean('add')) {
            $this->addRow();
        }
    }

    #[Computed]
    public function aiAvailable(): bool
    {
        return filled(config('prism.providers.openai.api_key'));
    }

    /**
     * The viewer's current AI quota for the estimations pool, for the usage meter under the button.
     */
    #[Computed]
    public function aiQuota(): QuotaDecision
    {
        return app(EnsureAiQuota::class)->evaluate(auth()->user(), AiFeatureEnum::WorkoutSuggest);
    }

    /**
     * @return Collection<int, Exercise>
     */
    #[Computed]
    public function exercises(): Collection
    {
        return Exercise::query()->orderBy('category')->orderBy('name')->get();
    }

    /**
     * @return array<int, float>
     */
    #[Computed]
    public function metById(): array
    {
        return $this->exercises->mapWithKeys(fn (Exercise $e): array => [$e->id => (float) $e->met])->all();
    }

    #[Computed]
    public function bodyweightKg(): float
    {
        $calc = app(WorkoutCalorieCalculator::class);
        $grams = $calc->bodyweightGramsFor(auth()->user(), now()) ?? $calc->fallbackBodyweightGrams();

        return round($grams / 1000, 1);
    }

    public function suggest(): void
    {
        $this->validate(['focus' => ['required', 'string', 'min:3', 'max:500']]);
        $this->suggestError = null;

        if (! $this->aiAvailable) {
            $this->suggestError = __('AI suggestions are unavailable (no API key configured). Add exercises manually.');

            return;
        }

        $quota = app(EnsureAiQuota::class);

        if ($quota->evaluate(auth()->user(), AiFeatureEnum::WorkoutSuggest)->shouldBlock()) {
            $this->suggestError = __('You\'ve reached your free AI limit for this month. Upgrade to Pro for unlimited AI.');

            return;
        }

        try {
            $suggested = app(SuggestWorkout::class)->execute($this->focus);

            if ($suggested === []) {
                $this->suggestError = __('Could not suggest a workout. Try rephrasing or add exercises manually.');

                return;
            }

            $quota->recordInput(auth()->user(), AiFeatureEnum::WorkoutSuggest, $this->focus);

            if ($this->rows === [$this->emptyRow()]) {
                $this->rows = [];
            }

            foreach ($suggested as $item) {
                $this->rows[] = [
                    'exercise_id' => $item['exercise_id'],
                    'minutes' => $item['minutes'],
                    'reps' => $item['reps'],
                    'weight_kg' => '',
                    'hint' => $item['exercise_id'] === null ? $item['name'] : null,
                    'rationale' => $item['rationale'],
                ];
            }
        } catch (\Throwable $exception) {
            $this->suggestError = __('Could not suggest a workout.');

            Log::warning('workout.suggest_failed', [
                'user_id' => auth()->id(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function addRow(): void
    {
        $this->rows[] = $this->emptyRow();
    }

    private function emptyRow(): array
    {
        return [
            'exercise_id' => null,
            'minutes' => 10,
            'reps' => null,
            'weight_kg' => '',
            'hint' => null,
            'rationale' => '',
        ];
    }

    public function removeRow(int $index): void
    {
        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
    }

    public function rowCalories(array $row): int
    {
        $met = $this->metById[$row['exercise_id'] ?? 0] ?? null;
        $minutes = (float) ($row['minutes'] ?? 0);

        if ($met === null || $minutes <= 0) {
            return 0;
        }

        return (int) round($met * 3.5 * $this->bodyweightKg / 200 * $minutes);
    }

    public function save(): void
    {
        $data = $this->validate([
            'startedAt' => ['required', 'date'],
            'perceivedExertion' => ['nullable', 'integer', 'min:1', 'max:10'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.exercise_id' => ['required', 'integer', 'exists:exercises,id'],
            'rows.*.minutes' => ['required', 'numeric', 'min:0', 'max:600'],
            'rows.*.reps' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'rows.*.weight_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        app(LogWorkout::class)->execute(
            user: auth()->user(),
            startedAt: $data['startedAt'],
            perceivedExertion: $data['perceivedExertion'] ?? null,
            notes: $data['notes'] ?? null,
            sets: $this->rows,
        );

        session()->flash('status', __('Workout logged.'));
        $this->reset(['focus', 'notes', 'perceivedExertion', 'rows', 'suggestError']);
        $this->startedAt = now()->format('Y-m-d\TH:i');
    }

    public function deleteWorkout(int $id): void
    {
        Workout::query()->where('user_id', auth()->id())->findOrFail($id)->delete();

        session()->flash('status', __('Workout removed.'));
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function recentWorkouts(): Collection
    {
        return Workout::query()
            ->where('user_id', auth()->id())
            ->with('sets.exercise')
            ->orderByDesc('started_at')
            ->limit(15)
            ->get();
    }

    #[Computed]
    public function todayCalories(): int
    {
        return (int) Workout::query()
            ->where('user_id', auth()->id())
            ->whereDate('started_at', today())
            ->sum('calories_kcal');
    }
}; ?>

@use('App\Services\Health\MetricFormatter')

<div class="space-y-5">
    <header>
        <flux:heading size="xl" level="1">{{ __('Workouts') }}</flux:heading>
        <flux:text>{{ __('Log training, get AI suggestions, and track the calories you burn.') }}</flux:text>
    </header>

    <flux:card>
        <div class="grid gap-5 sm:grid-cols-[1fr_2fr] sm:items-center">
            <div>
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Burned today') }}</flux:heading>
                <div class="mt-1 flex items-baseline gap-2 tabular-nums">
                    <span class="text-3xl font-semibold tracking-tight">{{ MetricFormatter::number($this->todayCalories) }}</span>
                    <span class="text-sm text-zinc-500 dark:text-zinc-400">kcal</span>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-3 border-zinc-100 max-sm:border-t max-sm:pt-4 sm:border-l sm:pl-6 dark:border-zinc-800">
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Bodyweight used') }}</dt>
                    <dd class="mt-1 text-lg font-medium tabular-nums sm:text-xl">{{ MetricFormatter::number($this->bodyweightKg) }} <span class="text-sm text-zinc-500 dark:text-zinc-400">kg</span></dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Recent sessions') }}</dt>
                    <dd class="mt-1 text-lg font-medium tabular-nums sm:text-xl">{{ $this->recentWorkouts->count() }}</dd>
                </div>
            </dl>
        </div>
    </flux:card>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(18rem,1fr)]">
        <flux:card class="min-w-0 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2" class="rv-card-title">{{ __('Log a workout') }}</flux:heading>
                <flux:button wire:cloak wire:click="addRow" variant="primary" icon="plus" type="button">{{ __('Add exercise') }}</flux:button>
            </div>

            <div class="grid items-end gap-4 sm:grid-cols-2">
                <flux:input wire:model="startedAt" :label="__('When')" type="datetime-local" />
                <flux:input wire:model="perceivedExertion" :label="__('Perceived effort (1–10)')" type="number" min="1" max="10" />
            </div>

            @if (! empty($rows))
                <form wire:submit="save" class="space-y-4">
                    @foreach ($rows as $index => $row)
                        <div class="space-y-3 rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/65" wire:key="workout-row-{{ $index }}">
                            <flux:select wire:model.live="rows.{{ $index }}.exercise_id" :label="__('Exercise')" required>
                                <flux:select.option value="">{{ __('Select exercise') }}</flux:select.option>
                                @foreach ($this->exercises->groupBy('category') as $exercises)
                                    <optgroup label="{{ $exercises->first()->category->label() }}">
                                        @foreach ($exercises as $exercise)
                                            <flux:select.option value="{{ $exercise->id }}">{{ __($exercise->name) }}</flux:select.option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </flux:select>
                            <div class="grid grid-cols-2 items-end gap-3 min-[390px]:grid-cols-3">
                                <flux:input wire:model.live="rows.{{ $index }}.minutes" :label="__('Minutes')" type="number" min="0" step="any" required />
                                <flux:input wire:model="rows.{{ $index }}.reps" :label="__('Reps')" type="number" min="0" />
                                <flux:input wire:model="rows.{{ $index }}.weight_kg" :label="__('Load (kg)')" type="number" min="0" step="any" />
                            </div>
                            @if (($row['hint'] ?? null) !== null && empty($row['exercise_id']))
                                <flux:text class="text-sm text-amber-700 dark:text-amber-400">{{ __('AI suggested “:name” — pick the closest match above.', ['name' => $row['hint']]) }}</flux:text>
                            @elseif (! empty($row['rationale']))
                                <flux:text>{{ $row['rationale'] }}</flux:text>
                            @endif
                            <div class="flex items-center justify-between gap-2 pt-1 text-sm">
                                <div class="flex items-center gap-2">
                                    <flux:text>{{ __('Calories') }}</flux:text>
                                    <span class="font-medium tabular-nums" aria-live="polite">{{ MetricFormatter::number($this->rowCalories($row)) }} kcal</span>
                                </div>
                                <flux:button wire:click="removeRow({{ $index }})" variant="ghost" icon="trash" type="button" :aria-label="__('Delete').' · '.__('Exercise').' '.($index + 1)" />
                            </div>
                        </div>
                    @endforeach

                    <flux:input wire:model="notes" :label="__('Notes')" />
                    @error('rows') <flux:text class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</flux:text> @enderror
                    @error('rows.*.exercise_id') <flux:text class="text-sm text-rose-600 dark:text-rose-400">{{ __('Pick an exercise for every row.') }}</flux:text> @enderror
                    <flux:button type="submit" variant="primary">{{ __('Log workout') }}</flux:button>
                </form>
            @endif

            <div class="border-t border-zinc-100 pt-5 dark:border-zinc-800">
                <flux:input wire:model="focus" :label="__('Ask the AI for a session')" :placeholder="__('e.g. 30 min full-body for fat loss')" />
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <flux:button wire:click="suggest" wire:loading.attr="disabled" wire:target="suggest" :disabled="! $this->aiAvailable" variant="filled" icon="sparkles">
                        <span wire:loading.remove wire:target="suggest">{{ __('Suggest with AI') }}</span>
                        <span wire:loading wire:target="suggest">{{ __('Suggesting…') }}</span>
                    </flux:button>
                    @unless ($this->aiAvailable)
                        <flux:text class="text-xs">{{ __('AI suggestions disabled — no API key.') }}</flux:text>
                    @endunless
                </div>
                <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="estimations" />
                @if ($suggestError)
                    <flux:callout variant="warning" class="mt-3">{{ $suggestError }}</flux:callout>
                @endif
            </div>
        </flux:card>

        <flux:card class="min-w-0">
            <flux:heading size="lg" level="2">{{ __('Recent workouts') }}</flux:heading>
            @if ($this->recentWorkouts->isEmpty())
                <div class="flex flex-col items-center gap-3 py-6 text-center">
                    <span class="grid size-12 place-items-center rounded-full bg-[#638cdb]/10 text-[#5077bd] dark:text-blue-300">
                        <flux:icon.bolt class="size-6" />
                    </span>
                    <flux:text>{{ __('Nothing logged yet.') }}</flux:text>
                </div>
            @else
                <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($this->recentWorkouts as $workout)
                        <li class="py-3 last:pb-0" wire:key="workout-{{ $workout->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <time datetime="{{ $workout->started_at->toIso8601String() }}" class="text-sm font-medium tabular-nums">{{ $workout->started_at->isoFormat('ll, HH:mm') }}</time>
                                <flux:button wire:click="deleteWorkout({{ $workout->id }})" wire:confirm="{{ __('Remove this workout?') }}" variant="ghost" icon="trash" :aria-label="__('Delete').' · '.$workout->started_at->isoFormat('ll, HH:mm')" />
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium tabular-nums dark:bg-zinc-800">{{ MetricFormatter::number((int) $workout->calories_kcal) }} kcal</span>
                                @if ($workout->perceived_exertion)
                                    <flux:text class="text-xs">{{ __('RPE :n', ['n' => $workout->perceived_exertion]) }}</flux:text>
                                @endif
                            </div>
                            <flux:text class="mt-2 wrap-anywhere">
                                {{ $workout->sets->map(fn ($set) => $set->exercise?->name)->filter()->map(fn ($name) => __($name))->implode(', ') ?: '—' }}
                            </flux:text>
                        </li>
                    @endforeach
                </ul>
            @endif
        </flux:card>
    </div>
</div>
