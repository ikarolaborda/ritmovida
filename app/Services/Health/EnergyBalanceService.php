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
     * Day-by-day balances for the last $days local calendar days ending today,
     * derived at read time from the rows already on the server (no snapshot
     * table — retroactive meal/workout edits are always reflected).
     *
     * Each day's BMR is the latest body composition known AT OR BEFORE that
     * day's end, so history does not rewrite itself when a newer reading lands.
     */
    public function historyForUser(User $user, int $days = 30): EnergyBalanceHistory
    {
        $timezone = (string) config('heartbeat.timezone', 'UTC');
        $windowDays = max(7, min(90, $days));

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $firstDay = $today->subDays($windowDays - 1);
        $startUtc = $firstDay->startOfDay()->utc();
        $endUtc = $today->endOfDay()->utc();

        $foodByDay = [];

        $user->meals()
            ->whereBetween('logged_at', [$startUtc, $endUtc])
            ->with('items.food')
            ->get()
            ->each(function (Meal $meal) use (&$foodByDay, $timezone): void {
                $day = $meal->logged_at->setTimezone($timezone)->toDateString();
                $foodByDay[$day] = ($foodByDay[$day] ?? 0) + $meal->totalCalories();
            });

        $exerciseByDay = [];
        $healthkitByDay = [];

        $user->workouts()
            ->whereBetween('started_at', [$startUtc, $endUtc])
            ->get(['id', 'source', 'calories_kcal', 'started_at'])
            ->each(function (Workout $workout) use (&$exerciseByDay, &$healthkitByDay, $timezone): void {
                $day = $workout->started_at->setTimezone($timezone)->toDateString();
                $kcal = (int) $workout->calories_kcal;
                $exerciseByDay[$day] = ($exerciseByDay[$day] ?? 0) + $kcal;

                if ($workout->source === WorkoutSourceEnum::HealthKit) {
                    $healthkitByDay[$day] = ($healthkitByDay[$day] ?? 0) + $kcal;
                }
            });

        $activeByDay = [];

        $user->dailyLogs()
            ->whereDate('logged_on', '>=', $firstDay->toDateString())
            ->whereDate('logged_on', '<=', $today->toDateString())
            ->get(['id', 'logged_on', 'active_energy_kcal'])
            ->each(function ($log) use (&$activeByDay): void {
                if ($log->active_energy_kcal !== null) {
                    $activeByDay[$log->logged_on->toDateString()] = (int) $log->active_energy_kcal;
                }
            });

        /*
         * All BMR-bearing readings up to the window end, oldest first, walked with
         * a cursor as the days advance so each day sees the BMR known at its end.
         */
        $bmrReadings = $user->scaleReadings()
            ->where('weight_g', '>', 0)
            ->where('measured_at', '<=', $endUtc)
            ->with('bodyComposition')
            ->orderBy('measured_at')
            ->get()
            ->filter(fn ($reading): bool => $reading->bodyComposition?->bmr_kcal !== null)
            ->values();

        $cursor = 0;
        $currentBmr = null;
        $entries = [];

        for ($offset = 0; $offset < $windowDays; $offset++) {
            $day = $firstDay->addDays($offset);
            $dayEndUtc = $day->endOfDay()->utc();
            $date = $day->toDateString();

            while ($cursor < $bmrReadings->count() && $bmrReadings[$cursor]->measured_at <= $dayEndUtc) {
                $currentBmr = (int) $bmrReadings[$cursor]->bodyComposition->bmr_kcal;
                $cursor++;
            }

            $foodKcal = $foodByDay[$date] ?? 0;
            $exerciseKcal = $exerciseByDay[$date] ?? 0;
            $healthkitKcal = $healthkitByDay[$date] ?? 0;
            $activeEnergy = $activeByDay[$date] ?? null;

            $movementKcal = $activeEnergy === null
                ? 0
                : max(0, $activeEnergy - $healthkitKcal);

            $balanceKcal = $currentBmr === null
                ? null
                : $foodKcal - ($currentBmr + $exerciseKcal + $movementKcal);

            $entries[] = new EnergyHistoryDay($date, new EnergyBalance(
                foodKcal: $foodKcal,
                exerciseKcal: $exerciseKcal,
                healthkitWorkoutKcal: $healthkitKcal,
                movementKcal: $movementKcal,
                bmrKcal: $currentBmr,
                balanceKcal: $balanceKcal,
            ));
        }

        return new EnergyBalanceHistory($entries, $timezone, $windowDays);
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
