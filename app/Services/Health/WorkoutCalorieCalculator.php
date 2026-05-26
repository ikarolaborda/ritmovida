<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Models\ScaleReading;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * MET-based energy expenditure for a workout.
 *
 * Per set: kcal = MET × 3.5 × bodyweight_kg / 200 × active_minutes (the ACSM
 * approximation). Only sets with a positive active duration contribute — a
 * strength set logged with reps/load but no time is not estimated, to avoid
 * inventing precision. The total is meant to be snapshotted on the workout.
 */
final class WorkoutCalorieCalculator
{
    private const FALLBACK_BODYWEIGHT_G = 70_000;

    /**
     * Bodyweight to charge the calculation against: the most recent real scale
     * reading at or before the workout (never a future reading), else the
     * fallback. Returns grams, or null when the fallback had to be used.
     */
    public function bodyweightGramsFor(User $user, ?CarbonInterface $at): ?int
    {
        $reading = ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('weight_g', '>', 0)
            ->when($at !== null, fn ($query) => $query->where('measured_at', '<=', $at))
            ->orderByDesc('measured_at')
            ->first();

        return $reading?->weight_g;
    }

    /**
     * @param  list<array{met: float, duration_s: int}>  $sets
     */
    public function totalKcal(array $sets, int $bodyweightG): int
    {
        $bodyweightKg = $bodyweightG / 1000;
        $total = 0.0;

        foreach ($sets as $set) {
            $minutes = (int) ($set['duration_s'] ?? 0) / 60;

            if ($minutes <= 0) {
                continue;
            }

            $total += (float) $set['met'] * 3.5 * $bodyweightKg / 200 * $minutes;
        }

        return (int) round($total);
    }

    public function fallbackBodyweightGrams(): int
    {
        return self::FALLBACK_BODYWEIGHT_G;
    }
}
