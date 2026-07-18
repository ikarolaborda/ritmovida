<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Profile;

use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_profile_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();
        $this->putJson('/api/v1/profile', [])->assertUnauthorized();
    }

    #[Test]
    public function it_returns_the_authenticated_user_with_its_profile(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonStructure(['data' => ['id', 'email', 'profile']]);
    }

    #[Test]
    public function it_upserts_the_profile_and_backfills_body_composition(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // A weigh-in that happened before the profile existed has blank metrics.
        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 75_000,
            'impedance_ohm' => 500,
        ]);

        $this->putJson('/api/v1/profile', [
            'sex' => 'male',
            'dob' => '1990-01-01',
            'height_cm' => 180,
            'activity_level' => 'moderate',
            'is_diabetic' => true,
            'diabetes_type' => 'type_2',
            'target_weight_g' => 80_000,
            'target_calories_kcal' => 2200,
        ])
            ->assertOk()
            ->assertJsonPath('data.profile.sex', 'male')
            ->assertJsonPath('data.profile.is_diabetic', true)
            ->assertJsonPath('data.profile.diabetes_type', 'type_2')
            ->assertJsonPath('data.profile.height_cm', '180.00');

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'height_cm' => 180,
            'is_diabetic' => true,
            'diabetes_type' => 'type_2',
            'target_weight_g' => 80_000,
        ]);

        // Recompute backfilled BMI (derivable from height + weight) on the prior reading.
        $this->assertNotNull($reading->fresh()->bodyComposition?->bmi);
    }

    #[Test]
    public function it_rejects_an_out_of_range_height(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['height_cm' => 9])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('height_cm');
    }

    #[Test]
    public function enabling_diabetes_tracking_requires_a_supported_diagnosed_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['is_diabetic' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('diabetes_type');

        $this->putJson('/api/v1/profile', [
            'is_diabetic' => true,
            'diabetes_type' => 'prediabetes',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('diabetes_type');
    }

    #[Test]
    public function disabling_diabetes_tracking_clears_the_type(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'is_diabetic' => true,
            'diabetes_type' => 'gestational',
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/profile', ['is_diabetic' => false])->assertOk();

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'is_diabetic' => false,
            'diabetes_type' => null,
        ]);
    }
}
