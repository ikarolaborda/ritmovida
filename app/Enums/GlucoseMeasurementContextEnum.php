<?php

declare(strict_types=1);

namespace App\Enums;

enum GlucoseMeasurementContextEnum: string
{
    case Fasting = 'fasting';
    case BeforeMeal = 'before_meal';
    case AfterMeal = 'after_meal';
    case Bedtime = 'bedtime';
    case Unspecified = 'unspecified';
}
