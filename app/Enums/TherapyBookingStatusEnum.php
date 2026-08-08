<?php

declare(strict_types=1);

namespace App\Enums;

enum TherapyBookingStatusEnum: string
{
    case Confirmed = 'confirmed';
    case CancelledByClient = 'cancelled_by_client';
    case CancelledByPractitioner = 'cancelled_by_practitioner';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Confirmed'),
            self::CancelledByClient => __('Cancelled by you'),
            self::CancelledByPractitioner => __('Cancelled by the practitioner'),
        };
    }

    public function isCancelled(): bool
    {
        return $this !== self::Confirmed;
    }
}
