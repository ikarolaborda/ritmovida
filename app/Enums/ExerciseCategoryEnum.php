<?php

declare(strict_types=1);

namespace App\Enums;

enum ExerciseCategoryEnum: string
{
    case Cardio = 'cardio';
    case Strength = 'strength';
    case Mobility = 'mobility';
    case Sport = 'sport';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cardio => __('Cardio'),
            self::Strength => __('Strength'),
            self::Mobility => __('Mobility'),
            self::Sport => __('Sport'),
            self::Other => __('Other'),
        };
    }
}
