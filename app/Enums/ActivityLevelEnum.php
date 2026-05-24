<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivityLevelEnum: string
{
    case Sedentary = 'sedentary';
    case Light = 'light';
    case Moderate = 'moderate';
    case Active = 'active';
    case VeryActive = 'very_active';

    /**
     * Multiplier applied to BMR for total daily energy expenditure estimates.
     */
    public function expenditureMultiplier(): float
    {
        return match ($this) {
            self::Sedentary => 1.2,
            self::Light => 1.375,
            self::Moderate => 1.55,
            self::Active => 1.725,
            self::VeryActive => 1.9,
        };
    }
}
