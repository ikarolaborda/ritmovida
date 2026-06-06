<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\DailyLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DailyActivityControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_records_a_daily_active_energy_total_for_a_date(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $response = $this->postJson('/api/v1/daily-activity', [
            'logged_on' => '2026-06-05',
            'active_energy_kcal' => 540,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.active_energy_kcal', 540)
            ->assertJsonPath('data.logged_on', '2026-06-05');

        $this->assertTrue(
            DailyLog::query()
                ->where('user_id', $user->id)
                ->whereDate('logged_on', '2026-06-05')
                ->where('active_energy_kcal', 540)
                ->exists(),
        );
    }

    #[Test]
    public function it_upserts_idempotently_overwriting_the_same_date(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 300])
            ->assertCreated();

        // A re-sync of the same day (the watch's corrected end-of-day total) updates
        // the existing row rather than creating a second one.
        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 615])
            ->assertOk()
            ->assertJsonPath('data.active_energy_kcal', 615);

        $this->assertSame(1, DailyLog::query()->where('user_id', $user->id)->count());
        $this->assertSame(615, DailyLog::query()->where('user_id', $user->id)->value('active_energy_kcal'));
    }

    #[Test]
    public function it_leaves_other_daily_log_fields_untouched_on_update(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        DailyLog::factory()->for($user)->create([
            'logged_on' => '2026-06-05',
            'steps' => 8000,
            'water_ml' => 2000,
        ]);

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 400])
            ->assertOk();

        $log = DailyLog::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame(400, $log->active_energy_kcal);
        $this->assertSame(8000, $log->steps);
        $this->assertSame(2000, $log->water_ml);
    }

    #[Test]
    public function it_rejects_a_token_without_the_measurements_write_ability(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['profile:read']);

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 400])
            ->assertForbidden();
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 400])
            ->assertUnauthorized();
    }

    #[Test]
    public function it_rejects_a_non_date_logged_on(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '06/05/2026', 'active_energy_kcal' => 400])
            ->assertJsonValidationErrors('logged_on');
    }

    #[Test]
    public function it_rejects_a_future_date(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $this->postJson('/api/v1/daily-activity', [
            'logged_on' => now()->addDay()->toDateString(),
            'active_energy_kcal' => 400,
        ])->assertJsonValidationErrors('logged_on');
    }

    #[Test]
    public function it_rejects_an_out_of_range_active_energy(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['measurements:write']);

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => 20001])
            ->assertJsonValidationErrors('active_energy_kcal');

        $this->postJson('/api/v1/daily-activity', ['logged_on' => '2026-06-05', 'active_energy_kcal' => -1])
            ->assertJsonValidationErrors('active_energy_kcal');
    }
}
