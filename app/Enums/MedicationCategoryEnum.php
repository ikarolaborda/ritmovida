<?php

declare(strict_types=1);

namespace App\Enums;

enum MedicationCategoryEnum: string
{
    case Medication = 'medication';
    case Hormonal = 'hormonal';
    case Supplement = 'supplement';

    public function label(): string
    {
        return match ($this) {
            self::Medication => __('Medication'),
            self::Hormonal => __('Hormonal therapy'),
            self::Supplement => __('Supplement'),
        };
    }
}
