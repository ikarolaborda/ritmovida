<?php

declare(strict_types=1);

namespace App\Enums;

enum GoalStatusEnum: string
{
    case Active = 'active';
    case Achieved = 'achieved';
    case Failed = 'failed';
    case Abandoned = 'abandoned';
}
