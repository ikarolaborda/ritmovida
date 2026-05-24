<?php

declare(strict_types=1);

namespace App\Services\Bluetooth;

use Carbon\CarbonImmutable;

/**
 * Decoded Mi Body Composition Scale 2 weight measurement.
 */
final class MiBcs2Measurement
{
    /**
     * @param  string  $rawHex  Lowercase hex of the original 13-byte BLE payload.
     */
    public function __construct(
        public readonly int $weightGrams,
        public readonly ?int $impedanceOhm,
        public readonly bool $stabilized,
        public readonly bool $hasImpedance,
        public readonly bool $unitIsLbs,
        public readonly CarbonImmutable $measuredAt,
        public readonly string $rawHex,
    ) {}

    public function weightKg(): float
    {
        return round($this->weightGrams / 1000.0, 2);
    }

    /**
     * @return array{
     *     measured_at: string,
     *     weight_g: int,
     *     impedance_ohm: int|null,
     *     stabilized: bool,
     *     has_impedance: bool,
     *     unit_is_lbs: bool,
     *     raw_hex: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'measured_at' => $this->measuredAt->toIso8601String(),
            'weight_g' => $this->weightGrams,
            'impedance_ohm' => $this->impedanceOhm,
            'stabilized' => $this->stabilized,
            'has_impedance' => $this->hasImpedance,
            'unit_is_lbs' => $this->unitIsLbs,
            'raw_hex' => $this->rawHex,
        ];
    }
}
