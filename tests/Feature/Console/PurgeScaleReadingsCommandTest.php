<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PurgeScaleReadingsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function reading(User $user, string $measuredAt, int $weightG = 92_400, bool $stabilized = false): ScaleReading
    {
        return ScaleReading::factory()->for($user)->create([
            'measured_at' => $measuredAt,
            'weight_g' => $weightG,
            'stabilized' => $stabilized,
        ]);
    }

    #[Test]
    public function it_previews_matching_readings_without_deleting_in_dry_run(): void
    {
        $user = User::factory()->create();
        $this->reading($user, '2026-06-02 09:04:10');
        $this->reading($user, '2026-06-02 09:04:40');

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--date' => '2026-06-02',
            '--minute' => '09:04',
        ])
            ->expectsOutputToContain('DRY RUN: 2 reading(s) would be deleted')
            ->assertSuccessful();

        $this->assertDatabaseCount('scale_readings', 2);
    }

    #[Test]
    public function it_deletes_matching_readings_and_cascades_body_composition_with_apply_force(): void
    {
        $user = User::factory()->create();
        $reading = $this->reading($user, '2026-06-02 09:04:10');
        BodyComposition::factory()->create([
            'user_id' => $user->id,
            'scale_reading_id' => $reading->id,
        ]);

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--date' => '2026-06-02',
            '--minute' => '09:04',
            '--apply' => true,
            '--force' => true,
        ])
            ->expectsOutputToContain('Deleted 1 reading(s)')
            ->assertSuccessful();

        $this->assertDatabaseCount('scale_readings', 0);
        $this->assertDatabaseCount('body_compositions', 0);
    }

    #[Test]
    public function it_does_not_touch_other_users_or_other_times(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $target = $this->reading($user, '2026-06-02 09:04:10');
        $sameMinuteOtherUser = $this->reading($other, '2026-06-02 09:04:10');
        $justBefore = $this->reading($user, '2026-06-02 09:03:59');
        $justAfter = $this->reading($user, '2026-06-02 09:05:00');

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--date' => '2026-06-02',
            '--minute' => '09:04',
            '--apply' => true,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('scale_readings', ['id' => $target->id]);
        $this->assertDatabaseHas('scale_readings', ['id' => $sameMinuteOtherUser->id]);
        $this->assertDatabaseHas('scale_readings', ['id' => $justBefore->id]);
        $this->assertDatabaseHas('scale_readings', ['id' => $justAfter->id]);
    }

    #[Test]
    public function it_restricts_to_unstable_rows_with_the_flag(): void
    {
        $user = User::factory()->create();
        $stable = $this->reading($user, '2026-06-02 09:04:30', 92_400, true);
        $unstable = $this->reading($user, '2026-06-02 09:04:10', 85_300, false);
        $zero = $this->reading($user, '2026-06-02 09:04:20', 0, true);

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--date' => '2026-06-02',
            '--minute' => '09:04',
            '--only-unstable' => true,
            '--apply' => true,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('scale_readings', ['id' => $stable->id]);
        $this->assertDatabaseMissing('scale_readings', ['id' => $unstable->id]);
        $this->assertDatabaseMissing('scale_readings', ['id' => $zero->id]);
    }

    #[Test]
    public function it_purges_the_whole_day_when_no_minute_is_given(): void
    {
        $user = User::factory()->create();
        $morning = $this->reading($user, '2026-06-02 09:04:10');
        $evening = $this->reading($user, '2026-06-02 21:00:00');
        $nextDay = $this->reading($user, '2026-06-03 00:00:00');

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--date' => '2026-06-02',
            '--apply' => true,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('scale_readings', ['id' => $morning->id]);
        $this->assertDatabaseMissing('scale_readings', ['id' => $evening->id]);
        $this->assertDatabaseHas('scale_readings', ['id' => $nextDay->id]);
    }

    #[Test]
    public function it_sweeps_junk_across_all_dates_when_date_is_omitted_with_only_unstable(): void
    {
        $user = User::factory()->create();
        $junkJune = $this->reading($user, '2026-06-02 09:04:10', 85_300, false);
        $junkMay = $this->reading($user, '2026-05-01 07:00:00', 0, true);
        $good = $this->reading($user, '2026-06-02 09:05:00', 92_400, true);

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--only-unstable' => true,
            '--apply' => true,
            '--force' => true,
        ])
            ->expectsOutputToContain('ALL DATES')
            ->assertSuccessful();

        $this->assertDatabaseMissing('scale_readings', ['id' => $junkJune->id]);
        $this->assertDatabaseMissing('scale_readings', ['id' => $junkMay->id]);
        $this->assertDatabaseHas('scale_readings', ['id' => $good->id]);
    }

    #[Test]
    public function it_refuses_a_date_less_run_without_the_junk_filter(): void
    {
        $user = User::factory()->create();
        $this->reading($user, '2026-06-02 09:04:10');

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--apply' => true,
            '--force' => true,
        ])
            ->expectsOutputToContain('--date (Y-m-d) is required')
            ->assertFailed();

        $this->assertDatabaseCount('scale_readings', 1);
    }

    #[Test]
    public function it_requires_exactly_one_identifier(): void
    {
        $user = User::factory()->create();

        $this->artisan('scale:purge-readings', [
            '--email' => $user->email,
            '--user-id' => $user->id,
            '--date' => '2026-06-02',
        ])
            ->expectsOutputToContain('exactly one of --email or --user-id')
            ->assertFailed();

        $this->artisan('scale:purge-readings', ['--date' => '2026-06-02'])
            ->expectsOutputToContain('exactly one of --email or --user-id')
            ->assertFailed();
    }

    #[Test]
    public function it_errors_on_an_unknown_user(): void
    {
        $this->artisan('scale:purge-readings', [
            '--email' => 'nobody@example.com',
            '--date' => '2026-06-02',
        ])
            ->expectsOutputToContain('No user found')
            ->assertFailed();
    }
}
