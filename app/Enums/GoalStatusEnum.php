<?php

declare(strict_types=1);

namespace App\Enums;

enum GoalStatusEnum: string
{
    case Active = 'active';
    case Achieved = 'achieved';
    case Failed = 'failed';
    case Abandoned = 'abandoned';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Achieved => __('Achieved'),
            self::Failed => __('Failed'),
            self::Abandoned => __('Abandoned'),
        };
    }
}
