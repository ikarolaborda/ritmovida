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
        $this->rows[] = [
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

<div class="space-y-6">
    <header>
        <flux:heading size="xl">{{ __('Workouts') }}</flux:heading>
        <flux:text>{{ __('Log training, get AI suggestions, and track the calories you burn.') }}</flux:text>
    </header>

    <div class="grid gap-4 sm:grid-cols-3">
        <flux:card>
            <flux:subheading>{{ __('Burned today') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ number_format($this->todayCalories) }} <span class="text-sm text-zinc-500">kcal</span></flux:heading>
        </flux:card>
        <flux:card>
            <flux:subheading>{{ __('Bodyweight used') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $this->bodyweightKg }} <span class="text-sm text-zinc-500">kg</span></flux:heading>
        </flux:card>
        <flux:card>
            <flux:subheading>{{ __('Recent sessions') }}</flux:subheading>
            <flux:heading size="lg" class="mt-1">{{ $this->recentWorkouts->count() }}</flux:heading>
        </flux:card>
    </div>

    <flux:card class="space-y-5">
        <flux:heading size="sm">{{ __('Log a workout') }}</flux:heading>

        <div class="grid gap-4 sm:grid-cols-3">
            <flux:input wire:model="startedAt" :label="__('When')" type="datetime-local" />
            <flux:input wire:model="perceivedExertion" :label="__('Perceived effort (1–10)')" type="number" min="1" max="10" />
        </div>

        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:input wire:model="focus" :label="__('Ask the AI for a session')" :placeholder="__('e.g. 30 min full-body for fat loss')" />
            <div class="mt-2 flex items-center gap-3">
                <flux:button wire:click="suggest" wire:loading.attr="disabled" wire:target="suggest" variant="filled" size="sm" icon="sparkles">
                    <span wire:loading.remove wire:target="suggest">{{ __('Suggest with AI') }}</span>
                    <span wire:loading wire:target="suggest">{{ __('Suggesting…') }}</span>
                </flux:button>
                <flux:button wire:click="addRow" variant="ghost" size="sm" icon="plus" type="button">{{ __('Add exercise') }}</flux:button>
                @unless ($this->aiAvailable)
                    <flux:text class="text-xs text-zinc-500">{{ __('AI suggestions disabled — no API key.') }}</flux:text>
                @endunless
            </div>
            <x-ai-quota-meter :entitled="$this->aiQuota->entitled" :used="$this->aiQuota->used" :limit="$this->aiQuota->limit ?? 0" pool="estimations" />
            @if ($suggestError)
                <flux:callout variant="warning" class="mt-3">{{ $suggestError }}</flux:callout>
            @endif
        </div>

        @if (! empty($rows))
            <div class="space-y-3">
                @foreach ($rows as $index => $row)
                    <div class="grid items-end gap-2 rounded-lg border border-zinc-200 p-3 sm:grid-cols-12 dark:border-zinc-700" wire:key="workout-row-{{ $index }}">
                        <flux:select wire:model.live="rows.{{ $index }}.exercise_id" :label="__('Exercise')" class="sm:col-span-5">
                            <flux:select.option value="">{{ __('Select exercise') }}</flux:select.option>
                            @foreach ($this->exercises as $exercise)
                                <flux:select.option value="{{ $exercise->id }}">{{ $exercise->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.live="rows.{{ $index }}.minutes" :label="__('Minutes')" type="number" class="sm:col-span-2" />
                        <flux:input wire:model="rows.{{ $index }}.reps" :label="__('Reps')" type="number" class="sm:col-span-2" />
                        <flux:input wire:model="rows.{{ $index }}.weight_kg" :label="__('Load (kg)')" type="number" class="sm:col-span-2" />
                        <div class="flex items-center justify-between gap-2 sm:col-span-1">
                            <flux:button wire:click="removeRow({{ $index }})" variant="ghost" size="sm" icon="trash" type="button" />
                        </div>
                        <div class="sm:col-span-12">
                            @if (($row['hint'] ?? null) !== null)
                                <flux:text class="text-xs text-amber-600 dark:text-amber-500">{{ __('AI suggested “:name” — pick the closest match above.', ['name' => $row['hint']]) }}</flux:text>
                            @elseif (! empty($row['rationale']))
                                <flux:text class="text-xs text-zinc-500">{{ $row['rationale'] }}</flux:text>
                            @endif
                            <flux:text class="text-xs text-zinc-400">{{ $this->rowCalories($row) }} kcal</flux:text>
                        </div>
                    </div>
                @endforeach
            </div>

            <flux:input wire:model="notes" :label="__('Notes')" />

            <flux:button wire:click="save" variant="primary">{{ __('Log workout') }}</flux:button>
            @error('rows') <flux:text class="text-xs text-rose-500">{{ $message }}</flux:text> @enderror
            @error('rows.*.exercise_id') <flux:text class="text-xs text-rose-500">{{ __('Pick an exercise for every row.') }}</flux:text> @enderror
        @endif
    </flux:card>

    <flux:card>
        <flux:heading size="sm">{{ __('Recent workouts') }}</flux:heading>

        @if ($this->recentWorkouts->isEmpty())
            <flux:text class="mt-2 text-sm text-zinc-500">{{ __('Nothing logged yet.') }}</flux:text>
        @else
            <div class="mt-3 space-y-3">
                @foreach ($this->recentWorkouts as $workout)
                    <div class="flex items-start justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="workout-{{ $workout->id }}">
                        <div>
                            <div class="flex items-center gap-2">
                                <flux:text class="text-xs text-zinc-500">{{ $workout->started_at->format('M j, H:i') }}</flux:text>
                                @if ($workout->perceived_exertion)
                                    <flux:badge size="sm" color="zinc">{{ __('RPE :n', ['n' => $workout->perceived_exertion]) }}</flux:badge>
                                @endif
                            </div>
                            <flux:text class="mt-1 text-sm">
                                {{ $workout->sets->map(fn ($s) => $s->exercise?->name)->filter()->implode(', ') ?: '—' }}
                            </flux:text>
                        </div>
                        <div class="flex items-center gap-2">
                            <flux:text variant="strong">{{ number_format((int) $workout->calories_kcal) }} kcal</flux:text>
                            <flux:button wire:click="deleteWorkout({{ $workout->id }})" wire:confirm="{{ __('Remove this workout?') }}" variant="ghost" size="sm" icon="trash" />
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
