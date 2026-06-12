<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\Meal;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetMealSummaryTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_meal_summary')
            ->for("Aggregate the user's meal log into per-day totals: kcal, protein g, carbs g, fat g, fiber g. Defaults to the last 7 days.")
            ->withNumberParameter('days', 'How many days back to aggregate (1–60).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_meal_summary', function () use ($days): string {
                $window = max(1, min(60, $days ?? 7));
                $from = now()->subDays($window);

                $meals = Meal::query()
                    ->where('user_id', $this->user->id)
                    ->where('logged_at', '>=', $from)
                    ->with('items.food')
                    ->orderBy('logged_at')
                    ->get();

                $byDay = [];

                foreach ($meals as $meal) {
                    $day = $meal->logged_at?->toDateString() ?? 'unknown';
                    $byDay[$day] ??= ['kcal' => 0.0, 'protein_g' => 0.0, 'carbs_g' => 0.0, 'fat_g' => 0.0, 'fiber_g' => 0.0];

                    foreach ($meal->items as $item) {
                        if ($item->food === null) {
                            continue;
                        }
                        $factor = (float) $item->grams / 100.0;
                        $byDay[$day]['kcal'] += (int) $item->food->kcal_per_100g * $factor;
                        $byDay[$day]['protein_g'] += (float) $item->food->protein_g_per_100g * $factor;
                        $byDay[$day]['carbs_g'] += (float) $item->food->carbs_g_per_100g * $factor;
                        $byDay[$day]['fat_g'] += (float) $item->food->fat_g_per_100g * $factor;
                        $byDay[$day]['fiber_g'] += (float) $item->food->fiber_g_per_100g * $factor;
                    }
                }

                ksort($byDay);

                $rounded = collect($byDay)
                    ->map(fn (array $row, string $date): array => [
                        'date' => $date,
                        'kcal' => (int) round($row['kcal']),
                        'protein_g' => round($row['protein_g'], 1),
                        'carbs_g' => round($row['carbs_g'], 1),
                        'fat_g' => round($row['fat_g'], 1),
                        'fiber_g' => round($row['fiber_g'], 1),
                    ])
                    ->values()
                    ->all();

                return json_encode([
                    'window_days' => $window,
                    'days' => $rounded,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
