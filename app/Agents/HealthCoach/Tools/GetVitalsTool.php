<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Enums\VitalKindEnum;
use App\Models\User;
use App\Models\VitalReading;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class GetVitalsTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('get_vitals')
            ->for("Return the user's recent heart-rate and blood-pressure readings synced from Apple Health: the latest resting heart rate, the latest blood pressure (systolic/diastolic), and recent daily heart-rate summaries (min/avg/max). Defaults to the last 30 days. Blood pressure comes from a paired cuff, not the watch.")
            ->withNumberParameter('days', 'How many days back to look (1–90).', required: false)
            ->using(fn (?int $days = null): string => $this->guard('get_vitals', function () use ($days): string {
                $window = max(1, min(90, $days ?? 30));
                $since = now()->subDays($window);

                $latestResting = $this->latest(VitalKindEnum::RestingHeartRate);
                $latestBp = $this->latest(VitalKindEnum::BloodPressure);

                $summaries = VitalReading::query()
                    ->where('user_id', $this->user->id)
                    ->where('kind', VitalKindEnum::HeartRateDailySummary->value)
                    ->where('measured_at', '>=', $since)
                    ->orderByDesc('measured_at')
                    ->limit(90)
                    ->get()
                    ->map(fn (VitalReading $r): array => [
                        'date' => $r->measured_at?->toDateString(),
                        'avg_bpm' => $r->primary_value,
                        'min_bpm' => $r->raw['min'] ?? null,
                        'max_bpm' => $r->raw['max'] ?? null,
                    ])
                    ->all();

                return json_encode([
                    'window_days' => $window,
                    'latest_resting_heart_rate_bpm' => $latestResting?->primary_value,
                    'latest_blood_pressure' => $latestBp !== null ? [
                        'systolic' => $latestBp->primary_value,
                        'diastolic' => $latestBp->secondary_value,
                        'measured_at' => $latestBp->measured_at?->toIso8601String(),
                    ] : null,
                    'daily_heart_rate_summaries' => $summaries,
                ], JSON_THROW_ON_ERROR);
            }));
    }

    private function latest(VitalKindEnum $kind): ?VitalReading
    {
        return VitalReading::query()
            ->where('user_id', $this->user->id)
            ->where('kind', $kind->value)
            ->orderByDesc('measured_at')
            ->first();
    }
}
