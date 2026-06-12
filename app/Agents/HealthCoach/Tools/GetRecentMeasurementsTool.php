<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\ScaleReading;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetRecentMeasurementsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_recent_measurements')
            ->for("Return the user's recent Mi Scale 2 readings — weight, impedance, and derived body composition (BMI, body fat %, water %, muscle/bone mass, BMR). Defaults to the last 14 days. Always includes `latest`, the most recent reading EVER — use it for current weight/BMR when the recent window is empty.")
            ->withNumberParameter('days', 'How many days back to look (1–90).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_recent_measurements', function () use ($days): string {
                $window = max(1, min(90, $days ?? 14));

                $rows = ScaleReading::query()
                    ->where('user_id', $this->user->id)
                    ->with('bodyComposition')
                    ->where('measured_at', '>=', now()->subDays($window))
                    ->orderBy('measured_at')
                    ->get()
                    ->map(fn (ScaleReading $r): array => $this->payload($r))
                    ->all();

                /*
                 * The latest reading regardless of window: without it, a user who
                 * last weighed in >window days ago looks like they have NO data
                 * and the coach wrongly claims it cannot estimate TDEE.
                 */
                $latest = ScaleReading::query()
                    ->where('user_id', $this->user->id)
                    ->where('weight_g', '>', 0)
                    ->with('bodyComposition')
                    ->orderByDesc('measured_at')
                    ->first();

                return json_encode([
                    'window_days' => $window,
                    'count' => count($rows),
                    'readings' => $rows,
                    'latest' => $latest !== null ? $this->payload($latest) : null,
                ], JSON_THROW_ON_ERROR);
            }));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ScaleReading $r): array
    {
        return [
            'measured_at' => $r->measured_at?->toIso8601String(),
            'weight_kg' => $r->weightInKg(),
            'impedance_ohm' => $r->impedance_ohm,
            'body_fat_pct' => $r->bodyComposition?->body_fat_pct,
            'water_pct' => $r->bodyComposition?->water_pct,
            'muscle_mass_g' => $r->bodyComposition?->muscle_mass_g,
            'fat_free_mass_g' => $r->bodyComposition?->fat_free_mass_g,
            'ffmi_normalized' => $r->bodyComposition?->ffmi_normalized,
            'bmr_kcal' => $r->bodyComposition?->bmr_kcal,
            'bmi' => $r->bodyComposition?->bmi,
        ];
    }
}
