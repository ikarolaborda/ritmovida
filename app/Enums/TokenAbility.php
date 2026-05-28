<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Sanctum token abilities (scopes). The mobile app holds a full-access ('*')
 * token; narrowly-scoped tokens (e.g. an Apple Watch token) are granted only
 * the abilities they need and are enforced via the `ability`/`abilities`
 * middleware registered in bootstrap/app.php.
 */
enum TokenAbility: string
{
    case MeasurementsRead = 'measurements:read';
    case MeasurementsWrite = 'measurements:write';
    case WorkoutsWrite = 'workouts:write';
    case ProfileRead = 'profile:read';
}
