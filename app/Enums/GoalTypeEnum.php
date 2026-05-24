<?php

declare(strict_types=1);

namespace App\Enums;

enum GoalTypeEnum: string
{
    case Weight = 'weight';
    case BodyFat = 'body_fat';
    case Steps = 'steps';
    case Calories = 'calories';
    case Sleep = 'sleep';
    case Water = 'water';
    case WorkoutFrequency = 'workout_frequency';

    public function unit(): string
    {
        return match ($this) {
            self::Weight => 'kg',
            self::BodyFat => '%',
            self::Steps => 'steps',
            self::Calories => 'kcal',
            self::Sleep => 'minutes',
            self::Water => 'ml',
            self::WorkoutFrequency => 'sessions',
        };
    }
}
