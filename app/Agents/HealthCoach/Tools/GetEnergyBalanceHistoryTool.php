<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\User;
use App\Services\Health\DeficitProjectionService;
use App\Services\Health\EnergyBalanceService;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

/**
 * Hands the coach the SAME deterministic deficit history/trend/goal/today
 * payload the dashboard and mobile app render, so its advice ("at this rate
 * you'll reach X kg by Y") always narrates the figures the user is looking at.
 */
final class GetEnergyBalanceHistoryTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_energy_balance_history')
            ->for('Return the user\'s day-by-day calorie balance history (food vs BMR+exercise+movement; negative = deficit), the average-deficit trend with estimated weekly kg rate and goal ETA, the weight-goal calorie budget, and today\'s remaining-calorie budget. All figures are precomputed — interpret them, never recompute. Defaults to the last 30 days.')
            ->withNumberParameter('days', 'How many days back to look (7-90).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_energy_balance_history', function () use ($days): string {
                $history = app(EnergyBalanceService::class)->historyForUser($this->user, $days ?? 30);
                $projection = app(DeficitProjectionService::class)->forUser($this->user, $history);

                return json_encode([
                    'timezone' => $history->timezone,
                    'window_days' => $history->windowDays,
                    'days' => $history->toArray(),
                    'summary' => $projection->summaryArray(),
                    'goal' => $projection->goalArray(),
                    'today' => $projection->todayArray(),
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
