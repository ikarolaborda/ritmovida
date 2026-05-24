<?php

declare(strict_types=1);

namespace App\Enums;

enum AiRecommendationKindEnum: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Adhoc = 'adhoc';
}
