<?php

declare(strict_types=1);

namespace App\Services\Health;

/**
 * One calendar day inside an {@see EnergyBalanceHistory} window. The date is the
 * user's LOCAL day (HEARTBEAT_TIMEZONE) the underlying rows were bucketed into.
 *
 * A day is "eligible" for trend math only when food was actually logged AND a
 * balance could be computed — a day with no meals is almost always an unlogged
 * day, not a fast, and including it would fabricate an enormous deficit.
 */
final readonly class EnergyHistoryDay
{
    public function __construct(
        public string $date,
        public EnergyBalance $balance,
    ) {}

    public function hasFood(): bool
    {
        return $this->balance->foodKcal > 0;
    }

    public function isEligible(): bool
    {
        return $this->hasFood() && $this->balance->balanceAvailable();
    }

    /**
     * @return array{date: string, food_kcal: int, exercise_kcal: int, movement_kcal: int, bmr_kcal: int|null, balance_kcal: int|null, balance_available: bool, is_deficit: bool, has_food: bool}
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'food_kcal' => $this->balance->foodKcal,
            'exercise_kcal' => $this->balance->exerciseKcal,
            'movement_kcal' => $this->balance->movementKcal,
            'bmr_kcal' => $this->balance->bmrKcal,
            'balance_kcal' => $this->balance->balanceKcal,
            'balance_available' => $this->balance->balanceAvailable(),
            'is_deficit' => $this->balance->isDeficit(),
            'has_food' => $this->hasFood(),
        ];
    }
}
