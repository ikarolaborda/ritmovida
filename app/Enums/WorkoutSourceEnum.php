<?php

declare(strict_types=1);

namespace App\Enums;

enum WorkoutSourceEnum: string
{
    case Manual = 'manual';
    case HealthKit = 'healthkit';

    /**
     * Whether workouts of this source originated from Heartbeat itself (a user
     * entry or our own MET-derived calorie calc) rather than being imported from
     * an external store. Non-authoritative (HealthKit-origin) workouts must be
     * excluded from re-export to HealthKit to prevent sync loops. A null source
     * is treated as Manual (legacy rows) and is therefore authoritative.
     */
    public function isAuthoritative(): bool
    {
        return $this !== self::HealthKit;
    }
}
