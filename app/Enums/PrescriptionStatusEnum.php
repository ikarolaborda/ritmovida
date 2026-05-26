<?php

declare(strict_types=1);

namespace App\Enums;

enum PrescriptionStatusEnum: string
{
    case Pending = 'pending';
    case Parsed = 'parsed';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Parsed => __('Parsed'),
            self::Confirmed => __('Imported'),
            self::Failed => __('Failed'),
        };
    }
}
