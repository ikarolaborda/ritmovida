<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Enums\WorkoutSourceEnum;
use App\Models\Meal;
use App\Models\User;
use App\Models\Workout;
use Carbon\CarbonImmutable;

/**
 * Computes a user's daily energy balance (intake vs expenditure) from the data
 * already on the server. The arithmetic is fully deterministic — the AI only ever
 * interprets the resulting numbers, it never produces them.
 *
 * Double-count invariant: the stored daily `active_energy_kcal` is the GROSS Apple
 * "Move" total, which already includes energy burned during HealthKit workouts.
 * Those same workouts are also imported as `Workout` rows, so non-workout movement
 * is derived as `active_energy_kcal - (HealthKit workout kcal)`, clamped at zero.
 * Manual / MET-derived workouts are NOT part of the Move total and are therefore
 * never subtracted.
 */
final class EnergyBalanceService
{
    public function forUser(User $user, ?CarbonImmutable $date = null): EnergyBalance
    {
        $timezone = (string) config('heartbeat.timezone', 'UTC');
        $localDay = ($date ?? CarbonImmutable::now($timezone))->setTimezone($timezone);

        /*
         * Stored timestamps are UTC; the day is the user's local calendar day. Convert
         * the local-day bounds to UTC so the comparison is unambiguous regardless of the
         * configured timezone (a no-op when it is UTC).
         */
        $startUtc = $localDay->startOfDay()->utc();
        $endUtc = $localDay->endOfDay()->utc();

        $foodKcal = $user->meals()
            ->whereBetween('logged_at', [$startUtc, $endUtc])
            ->with('items.food')
            ->get()
            ->sum(fn (Meal $meal): int => $meal->totalCalories());

        $workouts = $user->workouts()
            ->whereBetween('started_at', [$startUtc, $endUtc])
            ->get(['id', 'source', 'calories_kcal']);

        $exerciseKcal = (int) $workouts->sum('calories_kcal');

        $healthkitWorkoutKcal = (int) $workouts
            ->where('source', WorkoutSourceEnum::HealthKit)
            ->sum('calories_kcal');

        $activeEnergyKcal = $user->dailyLogs()
            ->whereDate('logged_on', $localDay->toDateString())
            ->value('active_energy_kcal');

        $movementKcal = $activeEnergyKcal === null
            ? 0
            : max(0, (int) $activeEnergyKcal - $healthkitWorkoutKcal);

        $bmrKcal = $this->latestBmr($user);

        $balanceKcal = $bmrKcal === null
            ? null
            : (int) $foodKcal - ($bmrKcal + $exerciseKcal + $movementKcal);

        return new EnergyBalance(
            foodKcal: (int) $foodKcal,
            exerciseKcal: $exerciseKcal,
            healthkitWorkoutKcal: $healthkitWorkoutKcal,
            movementKcal: $movementKcal,
            bmrKcal: $bmrKcal,
            balanceKcal: $balanceKcal,
        );
    }

    /**
     * The resting burn from the user's most recent body composition. Null when
     * no reading exists yet, or when the profile is too incomplete to derive it.
     */
    private function latestBmr(User $user): ?int
    {
        $reading = $user->scaleReadings()
            ->where('weight_g', '>', 0)
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->first();

        $bmr = $reading?->bodyComposition?->bmr_kcal;

        return $bmr !== null ? (int) $bmr : null;
    }
}
