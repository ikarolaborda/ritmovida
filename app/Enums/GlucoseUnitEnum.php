<?php

declare(strict_types=1);

namespace App\Enums;

enum GlucoseUnitEnum: string
{
    case MilligramsPerDeciliter = 'mg/dL';
    case MillimolesPerLiter = 'mmol/L';

    public function toMilligramsPerDeciliter(float $value): int
    {
        return match ($this) {
            self::MilligramsPerDeciliter => (int) round($value),
            self::MillimolesPerLiter => (int) round($value * 18.0182),
        };
    }
}
