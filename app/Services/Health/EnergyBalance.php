<?php

declare(strict_types=1);

namespace App\Services\Health;

/**
 * A single day's energy picture, computed deterministically (never by the AI).
 *
 * Sign convention for {@see self::$balanceKcal}: it is intake minus expenditure,
 * so a NEGATIVE value is a calorie deficit and a positive value a surplus. It is
 * null when no BMR is known yet (no profile/reading) — the balance is then
 * genuinely unknown rather than zero, and callers must show an "unavailable"
 * state instead of computing against a 0 resting burn.
 */
final readonly class EnergyBalance
{
    public function __construct(
        public int $foodKcal,
        public int $exerciseKcal,
        public int $healthkitWorkoutKcal,
        public int $movementKcal,
        public ?int $bmrKcal,
        public ?int $balanceKcal,
    ) {}

    public function balanceAvailable(): bool
    {
        return $this->balanceKcal !== null;
    }

    /**
     * Total active energy burned today (logged/derived workouts + non-workout
     * movement), with no double counting of HealthKit workout energy.
     */
    public function activeKcal(): int
    {
        return $this->exerciseKcal + $this->movementKcal;
    }

    public function isDeficit(): bool
    {
        return $this->balanceKcal !== null && $this->balanceKcal < 0;
    }
}
