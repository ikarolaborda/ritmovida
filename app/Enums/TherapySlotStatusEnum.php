<?php

declare(strict_types=1);

namespace App\Enums;

enum TherapySlotStatusEnum: string
{
    case Open = 'open';
    case Booked = 'booked';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Booked => __('Booked'),
            self::Blocked => __('Blocked'),
        };
    }
}
