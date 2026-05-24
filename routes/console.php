<?php

declare(strict_types=1);

use App\Jobs\GenerateWeeklyCoachingReport;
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
