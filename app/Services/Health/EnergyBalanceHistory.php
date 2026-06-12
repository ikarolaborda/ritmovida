<?php

declare(strict_types=1);

namespace App\Services\Health;

/**
 * A contiguous, oldest-first window of daily energy balances ending today
 * (local time). Days the user logged nothing still appear — with zero food and
 * whatever burn data exists — so charts can show honest gaps.
 */
final readonly class EnergyBalanceHistory
{
    /**
     * @param  list<EnergyHistoryDay>  $days
     */
    public function __construct(
        public array $days,
        public string $timezone,
        public int $windowDays,
    ) {}

    /**
     * @return list<EnergyHistoryDay>
     */
    public function eligibleDays(): array
    {
        return array_values(array_filter($this->days, fn (EnergyHistoryDay $day): bool => $day->isEligible()));
    }

    public function loggedDaysCount(): int
    {
        return count(array_filter($this->days, fn (EnergyHistoryDay $day): bool => $day->hasFood()));
    }

    public function today(): EnergyHistoryDay
    {
        return $this->days[count($this->days) - 1];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(fn (EnergyHistoryDay $day): array => $day->toArray(), $this->days);
    }
}
