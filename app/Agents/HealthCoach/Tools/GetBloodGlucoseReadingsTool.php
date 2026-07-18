<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\BloodGlucoseReading;
use App\Models\User;
use Illuminate\Support\Collection;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetBloodGlucoseReadingsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_blood_glucose_readings')
            ->for("Return this diabetic user's recent morning/evening blood-glucose journal, in both mg/dL and mmol/L, grouped only by comparable period and measurement context. This journal supplements rather than replaces prescribed BGM or CGM. Never derive medication or insulin changes from it.")
            ->withNumberParameter('days', 'How many days back to look (1–90).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_blood_glucose_readings', function () use ($days): string {
                $window = max(1, min(90, $days ?? 30));
                $profile = $this->user->profile;

                $readings = BloodGlucoseReading::query()
                    ->where('user_id', $this->user->id)
                    ->where('measured_at', '>=', now()->subDays($window))
                    ->orderByDesc('measured_at')
                    ->limit(180)
                    ->get();

                $comparableGroups = $readings
                    ->groupBy(fn (BloodGlucoseReading $reading): string => $reading->period->value.':'.$reading->measurement_context->value)
                    ->map(function (Collection $group, string $key): array {
                        [$period, $context] = explode(':', $key, 2);

                        return [
                            'period' => $period,
                            'measurement_context' => $context,
                            'count' => $group->count(),
                            'average_mg_dl' => round((float) $group->avg('value_mg_dl'), 1),
                            'minimum_mg_dl' => $group->min('value_mg_dl'),
                            'maximum_mg_dl' => $group->max('value_mg_dl'),
                        ];
                    })
                    ->values()
                    ->all();

                return json_encode([
                    'profile' => [
                        'is_diabetic' => $profile?->is_diabetic ?? false,
                        'diabetes_type' => $profile?->diabetes_type?->value,
                    ],
                    'window_days' => $window,
                    'monitoring_scope' => 'Two daily journal slots only; not a replacement for prescribed finger-stick monitoring or CGM.',
                    'low_readings_count' => $readings->where('value_mg_dl', '<', 70)->count(),
                    'comparable_group_summaries' => $comparableGroups,
                    'readings' => $readings->map(fn (BloodGlucoseReading $reading): array => [
                        'measured_at' => $reading->measured_at?->toIso8601String(),
                        'recorded_date' => $reading->recorded_date?->toDateString(),
                        'period' => $reading->period->value,
                        'measurement_context' => $reading->measurement_context->value,
                        'value_mg_dl' => $reading->value_mg_dl,
                        'value_mmol_l' => $reading->valueInMillimolesPerLiter(),
                        'notes' => $reading->notes,
                    ])->all(),
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
