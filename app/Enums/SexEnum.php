<?php

declare(strict_types=1);

namespace App\Enums;

enum SexEnum: string
{
    case Female = 'female';
    case Male = 'male';
    case Other = 'other';
}
