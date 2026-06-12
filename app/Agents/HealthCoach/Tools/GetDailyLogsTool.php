<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\DailyLog;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetDailyLogsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_daily_logs')
            ->for("Return the user's daily wellbeing log entries (water_ml, sleep_minutes, steps, mood, notes). Defaults to the last 7 days.")
            ->withNumberParameter('days', 'How many days back to look (1–60).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_daily_logs', function () use ($days): string {
                $window = max(1, min(60, $days ?? 7));

                $rows = DailyLog::query()
                    ->where('user_id', $this->user->id)
                    ->where('logged_on', '>=', now()->subDays($window)->toDateString())
                    ->orderBy('logged_on')
                    ->get()
                    ->map(fn (DailyLog $row): array => [
                        'date' => $row->logged_on?->toDateString(),
                        'water_ml' => $row->water_ml,
                        'sleep_minutes' => $row->sleep_minutes,
                        'steps' => $row->steps,
                        'mood' => $row->mood?->value,
                        'notes' => $row->notes,
                    ])
                    ->all();

                return json_encode([
                    'window_days' => $window,
                    'count' => count($rows),
                    'logs' => $rows,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
