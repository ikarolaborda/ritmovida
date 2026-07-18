<?php

declare(strict_types=1);

namespace App\Enums;

enum GlucosePeriodEnum: string
{
    case Morning = 'morning';
    case Evening = 'evening';
}
