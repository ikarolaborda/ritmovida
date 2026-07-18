<?php

declare(strict_types=1);

namespace App\Enums;

enum DiabetesTypeEnum: string
{
    case Type1 = 'type_1';
    case Type2 = 'type_2';
    case Gestational = 'gestational';
    case Other = 'other';
}
