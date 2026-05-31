<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Restricts a daily-log query to a single calendar day for the mobile day
 * selector. The day boundary is the app's configured timezone (not UTC), so a
 * late-evening entry doesn't bleed into the next day's view.
 */
trait FiltersByDay
{
    protected function applyDayWindow(Builder $query, ?Carbon $date, string $column): void
    {
        if ($date === null) {
            return;
        }

        $tz = (string) config('heartbeat.timezone', 'UTC');
        $start = CarbonImmutable::parse($date->format('Y-m-d'), $tz)->startOfDay();

        $query->where($column, '>=', $start)
            ->where($column, '<', $start->addDay());
    }
}
