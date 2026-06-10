<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Models\ScaleReading;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetRecentMeasurementsTool
{
    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_recent_measurements')
            ->for("Return the user's recent Mi Scale 2 readings — weight, impedance, and derived body composition (BMI, body fat %, water %, muscle/bone mass, BMR). Defaults to the last 14 days.")
            ->withNumberParameter('days', 'How many days back to look (1–90).', required: false)
            ->using(function (?int $days = null): string {
                $window = max(1, min(90, $days ?? 14));

                $rows = ScaleReading::query()
                    ->where('user_id', $this->user->id)
                    ->with('bodyComposition')
                    ->where('measured_at', '>=', now()->subDays($window))
                    ->orderBy('measured_at')
                    ->get()
                    ->map(fn (ScaleReading $r): array => [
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
                    ])
                    ->all();

                return json_encode([
                    'window_days' => $window,
                    'count' => count($rows),
                    'readings' => $rows,
                ], JSON_THROW_ON_ERROR);
            });
    }
}
