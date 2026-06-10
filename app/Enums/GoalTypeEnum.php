<?php

declare(strict_types=1);

namespace App\Enums;

enum GoalTypeEnum: string
{
    case Weight = 'weight';
    case BodyFat = 'body_fat';
    case MuscleMass = 'muscle_mass';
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
            self::MuscleMass => 'kg',
            self::Steps => 'steps',
            self::Calories => 'kcal',
            self::Sleep => 'minutes',
            self::Water => 'ml',
            self::WorkoutFrequency => 'sessions',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Weight => __('Weight'),
            self::BodyFat => __('Body fat'),
            self::MuscleMass => __('Muscle mass'),
            self::Steps => __('Steps'),
            self::Calories => __('Calories'),
            self::Sleep => __('Sleep'),
            self::Water => __('Water'),
            self::WorkoutFrequency => __('Workout frequency'),
        };
    }

    /**
     * Point metrics describe a current state (weight, body fat): progress is a
     * direction-aware comparison to target, not an accumulation — no bar.
     */
    public function isPointMetric(): bool
    {
        return match ($this) {
            self::Weight, self::BodyFat, self::MuscleMass => true,
            default => false,
        };
    }

    /**
     * 'lower_is_better' for reduction targets (weight, body fat). Muscle mass is
     * a point metric the user builds UP toward; accumulate metrics also grow.
     */
    public function direction(): string
    {
        return match ($this) {
            self::Weight, self::BodyFat => 'lower_is_better',
            default => 'higher_is_better',
        };
    }
}
