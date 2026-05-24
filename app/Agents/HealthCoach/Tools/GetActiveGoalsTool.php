<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Enums\GoalStatusEnum;
use App\Models\Goal;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetActiveGoalsTool
{
    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_active_goals')
            ->for("Return the user's currently-active goals (type, target value with unit, period, start date).")
            ->using(function (): string {
                $goals = Goal::query()
                    ->where('user_id', $this->user->id)
                    ->where('status', GoalStatusEnum::Active->value)
                    ->orderByDesc('starts_on')
                    ->get()
                    ->map(fn (Goal $g): array => [
                        'type' => $g->type?->value,
                        'target_value' => $g->target_value,
                        'unit' => $g->type?->unit(),
                        'period' => $g->period?->value,
                        'starts_on' => $g->starts_on?->toDateString(),
                        'ends_on' => $g->ends_on?->toDateString(),
                    ])
                    ->all();

                return json_encode([
                    'count' => count($goals),
                    'goals' => $goals,
                ], JSON_THROW_ON_ERROR);
            });
    }
}
