<?php

declare(strict_types=1);

namespace App\Enums;

enum MoodEnum: string
{
    case Awful = 'awful';
    case Low = 'low';
    case Neutral = 'neutral';
    case Good = 'good';
    case Great = 'great';
}
