<?php

declare(strict_types=1);

namespace App\Actions\DailyLogs;

use App\Models\DailyLog;
use App\Models\User;

/**
 * Idempotently records the gross daily active-energy total for a user-local date.
 * Upserts on the (user_id, logged_on) unique key so a re-sync of the same day
 * overwrites the previous total (the watch's corrected end-of-day figure wins)
 * rather than creating a duplicate row. Only the active-energy column is touched,
 * leaving steps/water/sleep/mood for that day intact.
 */
final class IngestDailyActivity
{
    public function execute(User $user, string $loggedOn, int $activeEnergyKcal): DailyLog
    {
        // Match on the date part: logged_on is a date cast persisted with a
        // midnight time component, so a bare 'Y-m-d' equality would never find
        // the existing row and the unique (user_id, logged_on) key would then
        // reject the duplicate insert on re-sync.
        $log = DailyLog::query()
            ->where('user_id', $user->id)
            ->whereDate('logged_on', $loggedOn)
            ->first();

        if ($log === null) {
            $log = new DailyLog;
            $log->user_id = $user->id;
            $log->logged_on = $loggedOn;
        }

        $log->active_energy_kcal = $activeEnergyKcal;
        $log->save();

        return $log;
    }
}
