<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\User;
use App\Models\Workout;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetWorkoutSummaryTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_workout_summary')
            ->for("Summarize the user's workouts in the requested window: count, total active minutes, average RPE, and breakdown by exercise category.")
            ->withNumberParameter('days', 'How many days back to aggregate (1–60).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_workout_summary', function () use ($days): string {
                $window = max(1, min(60, $days ?? 7));

                $workouts = Workout::query()
                    ->where('user_id', $this->user->id)
                    ->where('started_at', '>=', now()->subDays($window))
                    ->with('sets.exercise')
                    ->orderBy('started_at')
                    ->get();

                $totalMinutes = 0;
                $totalCalories = 0;
                $rpeSum = 0;
                $rpeCount = 0;
                $byCategory = [];
                $list = [];

                foreach ($workouts as $workout) {
                    $duration = $workout->started_at && $workout->ended_at
                        ? (int) $workout->started_at->diffInMinutes($workout->ended_at)
                        : null;

                    if ($duration !== null) {
                        $totalMinutes += $duration;
                    }
                    if ($workout->perceived_exertion !== null) {
                        $rpeSum += $workout->perceived_exertion;
                        $rpeCount++;
                    }

                    $totalCalories += (int) $workout->calories_kcal;

                    foreach ($workout->sets as $set) {
                        $cat = $set->exercise?->category?->value ?? 'other';
                        $byCategory[$cat] = ($byCategory[$cat] ?? 0) + 1;
                    }

                    $list[] = [
                        'started_at' => $workout->started_at?->toIso8601String(),
                        'duration_minutes' => $duration,
                        'rpe' => $workout->perceived_exertion,
                        'calories_kcal' => (int) $workout->calories_kcal,
                        'set_count' => $workout->sets->count(),
                    ];
                }

                return json_encode([
                    'window_days' => $window,
                    'workout_count' => $workouts->count(),
                    'total_active_minutes' => $totalMinutes,
                    'total_calories_burned_kcal' => $totalCalories,
                    'average_rpe' => $rpeCount > 0 ? round($rpeSum / $rpeCount, 1) : null,
                    'sets_by_category' => $byCategory,
                    'workouts' => $list,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
