<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Enums\GoalStatusEnum;
use App\Models\Goal;
use App\Models\User;
use App\Services\Health\GoalProgressCalculator;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetActiveGoalsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_active_goals')
            ->for("Return the user's currently-active goals with live progress: type, target value with unit, current value, progress percent (null for weight/body-fat which are state not accumulation), whether achieved, period, dates.")
            ->using(fn (): string => $this->guard('get_active_goals', function (): string {
                $calculator = app(GoalProgressCalculator::class);

                $goals = Goal::query()
                    ->where('user_id', $this->user->id)
                    ->where('status', GoalStatusEnum::Active->value)
                    ->orderByDesc('starts_on')
                    ->get()
                    ->map(function (Goal $g) use ($calculator): array {
                        $p = $calculator->forGoal($g);

                        return [
                            'type' => $g->type?->value,
                            'target_value' => $g->target_value,
                            'unit' => $g->type?->unit(),
                            'current_value' => $p['current_value'],
                            'progress_percent' => $p['progress_percent'],
                            'achieved' => $p['achieved'],
                            'period' => $g->period?->value,
                            'starts_on' => $g->starts_on?->toDateString(),
                            'ends_on' => $g->ends_on?->toDateString(),
                        ];
                    })
                    ->all();

                return json_encode([
                    'count' => count($goals),
                    'goals' => $goals,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
