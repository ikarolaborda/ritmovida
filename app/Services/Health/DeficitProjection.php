<?php

declare(strict_types=1);

namespace App\Services\Health;

/**
 * Deterministic deficit insights derived from an {@see EnergyBalanceHistory}.
 *
 * Two deliberately separate concepts (never blended):
 *  - the TREND ("at this rate…") comes from the historical average balance over
 *    eligible logged days, including the ETA toward an active weight goal;
 *  - the GOAL BUDGET ("to hit your goal by its date…") comes from the goal's
 *    own deadline and is what today's remaining-calorie budget is measured against.
 *
 * Every kg figure uses the ~7700 kcal/kg estimate — these are motivational
 * estimates, not medical guidance, and the UI copy must say so.
 */
final readonly class DeficitProjection
{
    public function __construct(
        public int $windowDays,
        public int $loggedDays,
        public int $eligibleDays,
        public bool $trendAvailable,
        public ?string $insufficientDataReason,
        public ?int $avgDailyBalanceKcal,
        public ?float $weeklyKgRate,
        public ?float $projected30dKg,
        public bool $goalBudgetAvailable,
        public ?float $goalTargetKg,
        public ?string $goalEndsOn,
        public ?int $requiredDailyDeficitKcal,
        public ?string $etaDate,
        public bool $todayAvailable,
        public int $foodSoFarKcal,
        public int $burnSoFarKcal,
        public ?int $todayRequiredDeficitKcal,
        public string $todayRequiredDeficitBasis,
        public ?int $remainingKcalToday,
        public ?float $exerciseHoursToOffset,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summaryArray(): array
    {
        return [
            'window_days' => $this->windowDays,
            'logged_days' => $this->loggedDays,
            'eligible_days' => $this->eligibleDays,
            'trend_available' => $this->trendAvailable,
            'insufficient_data_reason' => $this->insufficientDataReason,
            'avg_daily_balance_kcal' => $this->avgDailyBalanceKcal,
            'weekly_kg_rate' => $this->weeklyKgRate,
            'projected_30d_kg' => $this->projected30dKg,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function goalArray(): array
    {
        return [
            'goal_budget_available' => $this->goalBudgetAvailable,
            'target_kg' => $this->goalTargetKg,
            'ends_on' => $this->goalEndsOn,
            'required_daily_deficit_kcal' => $this->requiredDailyDeficitKcal,
            'eta_date' => $this->etaDate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function todayArray(): array
    {
        return [
            'available' => $this->todayAvailable,
            'food_so_far_kcal' => $this->foodSoFarKcal,
            'burn_so_far_kcal' => $this->burnSoFarKcal,
            'required_deficit_kcal' => $this->todayRequiredDeficitKcal,
            'required_deficit_basis' => $this->todayRequiredDeficitBasis,
            'remaining_kcal' => $this->remainingKcalToday,
            'exercise_hours_to_offset' => $this->exerciseHoursToOffset,
        ];
    }
}
