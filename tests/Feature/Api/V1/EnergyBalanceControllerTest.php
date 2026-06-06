<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\BodyComposition;
use App\Models\DailyLog;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EnergyBalanceControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_todays_energy_balance_matching_the_service(): void
    {
        $user = User::factory()->create();
        $reading = ScaleReading::factory()->for($user)->create(['weight_g' => 70_000, 'measured_at' => now()]);
        BodyComposition::factory()->for($user)->create(['scale_reading_id' => $reading->id, 'bmr_kcal' => 1_500]);

        Workout::factory()->for($user)->create(['started_at' => now(), 'calories_kcal' => 400, 'source' => null]);
        DailyLog::factory()->for($user)->create(['logged_on' => now()->toDateString(), 'active_energy_kcal' => 300]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/energy-balance')
            ->assertOk()
            ->assertJsonPath('data.exercise_kcal', 400)
            ->assertJsonPath('data.movement_kcal', 300)
            ->assertJsonPath('data.bmr_kcal', 1_500)
            ->assertJsonPath('data.balance_available', true)
            ->assertJsonPath('data.is_deficit', true);
    }

    #[Test]
    public function it_reports_an_unavailable_balance_without_a_bmr(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/energy-balance')
            ->assertOk()
            ->assertJsonPath('data.bmr_kcal', null)
            ->assertJsonPath('data.balance_kcal', null)
            ->assertJsonPath('data.balance_available', false)
            ->assertJsonPath('data.is_deficit', false);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->getJson('/api/v1/energy-balance')->assertUnauthorized();
    }
}
