<?php

declare(strict_types=1);

use App\Jobs\GenerateWeeklyCoachingReport;
use App\Jobs\SendPushNotification;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily();

Schedule::call(function (): void {
    User::query()->each(function (User $user): void {
        GenerateWeeklyCoachingReport::dispatch($user->id);
    });
})
    ->name('coach:weekly-reports')
    ->weeklyOn(1, '07:00')
    ->timezone(config('heartbeat.timezone', 'UTC'));

/*
 * End-of-day Apple Watch import nudge. iOS cannot wake itself at an exact time, so the
 * server fires a silent (content-available) push near day's end; the app then pulls the
 * full day's exercise + movement from HealthKit and uploads it. HealthKit background
 * delivery is the primary importer; this is the catch-all sweep. Only users with a
 * registered device are targeted.
 */
Schedule::call(function (): void {
    User::query()->whereHas('deviceTokens')->each(function (User $user): void {
        SendPushNotification::dispatch(
            userId: $user->id,
            title: '',
            body: '',
            data: ['type' => 'healthkit_eod_sync'],
            silent: true,
        );
    });
})
    ->name('healthkit:eod-activity-sync')
    ->dailyAt('23:50')
    ->timezone(config('heartbeat.timezone', 'UTC'));
