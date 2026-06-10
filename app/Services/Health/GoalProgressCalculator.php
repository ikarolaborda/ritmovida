<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Models\DailyLog;
use App\Models\Goal;
use App\Models\Meal;
use App\Models\ScaleReading;
use App\Models\Workout;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Computes a goal's progress from real tracked data.
 *
 * Two metric kinds (see GoalTypeEnum): POINT metrics (weight, body fat, muscle
 * mass) report the current state vs target as a direction-aware comparison with no bar;
 * ACCUMULATE metrics (calories, steps, water, sleep, workout frequency) report
 * an aggregate within the goal's current period window and a 0–100% bar.
 */
final class GoalProgressCalculator
{
    /**
     * @return array{type: string, label: string, unit: string, current_value: float|null, target_value: float, progress_percent: int|null, delta: float|null, direction: string, achieved: bool, period_start: string|null, period_end: string|null, as_of: string|null}
     */
    public function forGoal(Goal $goal): array
    {
        $type = $goal->type;
        $target = (float) $goal->target_value;

        [$start, $end] = $this->window($goal);

        $base = [
            'type' => $type->value,
            'label' => $type->label(),
            'unit' => $type->unit(),
            'target_value' => $target,
            'direction' => $type->direction(),
            'period_start' => $start?->toDateString(),
            'period_end' => $end?->copy()->subSecond()->toDateString(),
        ];

        if ($type->isPointMetric()) {
            return $this->pointProgress($goal, $base, $target);
        }

        return $this->accumulateProgress($goal, $base, $target, $start, $end);
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function pointProgress(Goal $goal, array $base, float $target): array
    {
        [$current, $asOf] = match ($goal->type->value) {
            'weight' => $this->latestWeightKg($goal),
            'body_fat' => $this->latestBodyFat($goal),
            'muscle_mass' => $this->latestMuscleMassKg($goal),
            default => [null, null],
        };

        $achieved = $current !== null && ($goal->type->direction() === 'lower_is_better'
            ? $current <= $target
            : $current >= $target);

        return [
            ...$base,
            'current_value' => $current,
            'progress_percent' => null,
            'delta' => $current !== null ? round($current - $target, 2) : null,
            'achieved' => $achieved,
            'as_of' => $asOf,
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function accumulateProgress(Goal $goal, array $base, float $target, CarbonInterface $start, CarbonInterface $end): array
    {
        $current = match ($goal->type->value) {
            'calories' => $this->caloriesForWindow($goal, $start, $end),
            'steps' => (float) $this->dailyLogSum($goal, 'steps', $start, $end),
            'water' => (float) $this->dailyLogSum($goal, 'water_ml', $start, $end),
            'sleep' => $this->dailyLogAverage($goal, 'sleep_minutes', $start, $end),
            'workout_frequency' => (float) $this->workoutsForWindow($goal, $start, $end),
            default => 0.0,
        };

        $percent = $target > 0 ? (int) min(100, round($current / $target * 100)) : null;

        return [
            ...$base,
            'current_value' => round($current, 2),
            'progress_percent' => $percent,
            'delta' => round($current - $target, 2),
            'achieved' => $current >= $target,
            'as_of' => CarbonImmutable::now()->toDateString(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(Goal $goal): array
    {
        $now = CarbonImmutable::now();

        return match ($goal->period?->value) {
            'daily' => [$now->startOfDay(), $now->startOfDay()->addDay()],
            'weekly' => [$now->startOfWeek(), $now->startOfWeek()->addWeek()],
            'monthly' => [$now->startOfMonth(), $now->startOfMonth()->addMonth()],
            default => [
                CarbonImmutable::parse($goal->starts_on)->startOfDay(),
                ($goal->ends_on !== null ? CarbonImmutable::parse($goal->ends_on) : $now)->startOfDay()->addDay(),
            ],
        };
    }

    /**
     * @return array{0: float|null, 1: string|null}
     */
    private function latestWeightKg(Goal $goal): array
    {
        $reading = ScaleReading::query()
            ->where('user_id', $goal->user_id)
            ->where('weight_g', '>', 0)
            ->orderByDesc('measured_at')
            ->first();

        return [$reading !== null ? round($reading->weight_g / 1000, 2) : null, $reading?->measured_at?->toDateString()];
    }

    /**
     * @return array{0: float|null, 1: string|null}
     */
    private function latestBodyFat(Goal $goal): array
    {
        $reading = ScaleReading::query()
            ->where('user_id', $goal->user_id)
            ->whereHas('bodyComposition', fn ($query) => $query->whereNotNull('body_fat_pct'))
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

        $fat = $reading?->bodyComposition?->body_fat_pct;

        return [$fat !== null ? (float) $fat : null, $reading?->measured_at?->toDateString()];
    }

    /**
     * @return array{0: float|null, 1: string|null}
     */
    private function latestMuscleMassKg(Goal $goal): array
    {
        $reading = ScaleReading::query()
            ->where('user_id', $goal->user_id)
            ->whereHas('bodyComposition', fn ($query) => $query->whereNotNull('muscle_mass_g'))
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

        $muscle = $reading?->bodyComposition?->muscle_mass_g;

        return [$muscle !== null ? round($muscle / 1000, 2) : null, $reading?->measured_at?->toDateString()];
    }

    private function caloriesForWindow(Goal $goal, CarbonInterface $start, CarbonInterface $end): float
    {
        return (float) Meal::query()
            ->where('user_id', $goal->user_id)
            ->where('logged_at', '>=', $start)
            ->where('logged_at', '<', $end)
            ->with('items.food')
            ->get()
            ->sum(fn (Meal $meal): int => $meal->totalCalories());
    }

    private function dailyLogSum(Goal $goal, string $column, CarbonInterface $start, CarbonInterface $end): int
    {
        return (int) DailyLog::query()
            ->where('user_id', $goal->user_id)
            ->where('logged_on', '>=', $start->toDateString())
            ->where('logged_on', '<', $end->toDateString())
            ->sum($column);
    }

    private function dailyLogAverage(Goal $goal, string $column, CarbonInterface $start, CarbonInterface $end): float
    {
        return (float) DailyLog::query()
            ->where('user_id', $goal->user_id)
            ->where('logged_on', '>=', $start->toDateString())
            ->where('logged_on', '<', $end->toDateString())
            ->whereNotNull($column)
            ->avg($column);
    }

    private function workoutsForWindow(Goal $goal, CarbonInterface $start, CarbonInterface $end): int
    {
        return Workout::query()
            ->where('user_id', $goal->user_id)
            ->where('started_at', '>=', $start)
            ->where('started_at', '<', $end)
            ->count();
    }
}
