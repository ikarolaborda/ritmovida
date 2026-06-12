<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Turns a deficit history into the deterministic numbers behind the motivational
 * copy ("at this rate you'll reach X kg by Y", "you can still eat Z today").
 * The AI never computes any of this — it only narrates these figures.
 */
final class DeficitProjectionService
{
    /**
     * The widely used ~7700 kcal per kg of body fat heuristic. An estimate by
     * nature; every consumer must present derived figures as approximate.
     */
    private const int KCAL_PER_KG = 7_700;

    private const int MIN_ELIGIBLE_DAYS = 7;

    /**
     * Eligible days must be reasonably recent — a burst of logging a month ago
     * must not drive today's motivation copy.
     */
    private const int RECENCY_WINDOW_DAYS = 21;

    private const int MIN_DAILY_DEFICIT_KCAL = 250;

    private const int MAX_DAILY_DEFICIT_KCAL = 1_000;

    private const int DEFAULT_DAILY_DEFICIT_KCAL = 500;

    private const int FALLBACK_KCAL_PER_EXERCISE_HOUR = 350;

    private const int MAX_ETA_DAYS = 730;

    public function forUser(User $user, EnergyBalanceHistory $history): DeficitProjection
    {
        $today = CarbonImmutable::now($history->timezone)->startOfDay();

        $eligible = $history->eligibleDays();
        $eligibleCount = count($eligible);

        $recencyCutoff = $today->subDays(self::RECENCY_WINDOW_DAYS - 1)->toDateString();
        $recentEligibleCount = count(array_filter(
            $eligible,
            fn (EnergyHistoryDay $day): bool => $day->date >= $recencyCutoff,
        ));

        $trendAvailable = $recentEligibleCount >= self::MIN_ELIGIBLE_DAYS;
        $insufficientDataReason = $trendAvailable ? null : 'not_enough_logged_days';

        $avgDailyBalanceKcal = null;
        $weeklyKgRate = null;
        $projected30dKg = null;

        if ($trendAvailable) {
            $sum = array_sum(array_map(
                fn (EnergyHistoryDay $day): int => (int) $day->balance->balanceKcal,
                $eligible,
            ));

            $avgDailyBalanceKcal = (int) round($sum / $eligibleCount);
            $weeklyKgRate = round($avgDailyBalanceKcal * 7 / self::KCAL_PER_KG, 2);
            $projected30dKg = round($avgDailyBalanceKcal * 30 / self::KCAL_PER_KG, 2);
        }

        $goal = $this->activeWeightGoal($user);
        $currentKg = $this->latestWeightKg($user);
        $goalTargetKg = $goal !== null ? (float) $goal->target_value : null;

        /*
         * The ETA only makes sense when the user is actually trending toward a
         * target below the current weight; a surplus trend or an already-reached
         * target must suppress it rather than produce a nonsense date.
         */
        $etaDate = null;

        if ($trendAvailable
            && $avgDailyBalanceKcal !== null
            && $avgDailyBalanceKcal < 0
            && $goalTargetKg !== null
            && $currentKg !== null
            && $currentKg > $goalTargetKg
        ) {
            $daysToTarget = (int) ceil(($currentKg - $goalTargetKg) * self::KCAL_PER_KG / abs($avgDailyBalanceKcal));

            if ($daysToTarget <= self::MAX_ETA_DAYS) {
                $etaDate = $today->addDays($daysToTarget)->toDateString();
            }
        }

        $goalEndsOn = $goal?->ends_on?->toDateString();
        $requiredDailyDeficitKcal = null;

        $goalBudgetAvailable = $goal !== null
            && $goalTargetKg !== null
            && $currentKg !== null
            && $currentKg > $goalTargetKg
            && $goal->ends_on !== null
            && $goal->ends_on->toDateString() > $today->toDateString();

        if ($goalBudgetAvailable) {
            $daysUntilDeadline = max(1, $today->diffInDays(CarbonImmutable::parse($goalEndsOn, $history->timezone)));
            $raw = ($currentKg - $goalTargetKg) * self::KCAL_PER_KG / $daysUntilDeadline;

            $requiredDailyDeficitKcal = (int) round(
                min(self::MAX_DAILY_DEFICIT_KCAL, max(self::MIN_DAILY_DEFICIT_KCAL, $raw)),
            );
        }

        $todayEntry = $history->today();
        $todayAvailable = $todayEntry->balance->balanceAvailable();

        $foodSoFarKcal = $todayEntry->balance->foodKcal;
        $burnSoFarKcal = ($todayEntry->balance->bmrKcal ?? 0) + $todayEntry->balance->activeKcal();

        $todayRequiredDeficitKcal = null;
        $todayRequiredDeficitBasis = $goalBudgetAvailable ? 'goal' : 'default';
        $remainingKcalToday = null;
        $exerciseHoursToOffset = null;

        if ($todayAvailable) {
            $todayRequiredDeficitKcal = $requiredDailyDeficitKcal ?? self::DEFAULT_DAILY_DEFICIT_KCAL;
            $remainingKcalToday = $burnSoFarKcal - $todayRequiredDeficitKcal - $foodSoFarKcal;

            if ($remainingKcalToday < 0) {
                $exerciseHoursToOffset = round(abs($remainingKcalToday) / $this->kcalPerExerciseHour($user), 1);
            }
        }

        return new DeficitProjection(
            windowDays: $history->windowDays,
            loggedDays: $history->loggedDaysCount(),
            eligibleDays: $eligibleCount,
            trendAvailable: $trendAvailable,
            insufficientDataReason: $insufficientDataReason,
            avgDailyBalanceKcal: $avgDailyBalanceKcal,
            weeklyKgRate: $weeklyKgRate,
            projected30dKg: $projected30dKg,
            goalBudgetAvailable: $goalBudgetAvailable,
            goalTargetKg: $goalTargetKg,
            goalEndsOn: $goalEndsOn,
            requiredDailyDeficitKcal: $requiredDailyDeficitKcal,
            etaDate: $etaDate,
            todayAvailable: $todayAvailable,
            foodSoFarKcal: $foodSoFarKcal,
            burnSoFarKcal: $burnSoFarKcal,
            todayRequiredDeficitKcal: $todayRequiredDeficitKcal,
            todayRequiredDeficitBasis: $todayRequiredDeficitBasis,
            remainingKcalToday: $remainingKcalToday,
            exerciseHoursToOffset: $exerciseHoursToOffset,
        );
    }

    private function activeWeightGoal(User $user): ?Goal
    {
        return $user->goals()
            ->where('type', GoalTypeEnum::Weight->value)
            ->where('status', GoalStatusEnum::Active->value)
            ->orderByDesc('created_at')
            ->first();
    }

    private function latestWeightKg(User $user): ?float
    {
        $weightG = $user->scaleReadings()
            ->where('weight_g', '>', 0)
            ->orderByDesc('measured_at')
            ->value('weight_g');

        return $weightG !== null ? round(((int) $weightG) / 1000, 2) : null;
    }

    /**
     * The user's own recent burn rate (last 30 days of workouts with a duration
     * and calories), so "Z hours of exercise" reflects how THEY train. Clamped
     * to a sane band; a moderate-effort fallback when there is no usable data.
     */
    private function kcalPerExerciseHour(User $user): float
    {
        $workouts = $user->workouts()
            ->where('started_at', '>=', now()->subDays(30))
            ->whereNotNull('ended_at')
            ->where('calories_kcal', '>', 0)
            ->get(['started_at', 'ended_at', 'calories_kcal']);

        $totalHours = 0.0;
        $totalKcal = 0;

        foreach ($workouts as $workout) {
            $hours = $workout->started_at->diffInMinutes($workout->ended_at) / 60;

            if ($hours > 0) {
                $totalHours += $hours;
                $totalKcal += (int) $workout->calories_kcal;
            }
        }

        if ($totalHours <= 0 || $totalKcal <= 0) {
            return (float) self::FALLBACK_KCAL_PER_EXERCISE_HOUR;
        }

        return min(1_500.0, max(100.0, $totalKcal / $totalHours));
    }
}
