<?php

declare(strict_types=1);

namespace App\Services\Health;

use Illuminate\Support\Number;

final class MetricFormatter
{
    /**
     * Format a displayed measurement, including decimal strings from model casts.
     *
     * @param  int|float|numeric-string  $value
     */
    public static function number(int|float|string $value, ?int $precision = null): string
    {
        return (string) Number::format(
            (float) $value,
            precision: $precision,
            maxPrecision: $precision === null ? 2 : null,
            locale: app()->getLocale(),
        );
    }
}
