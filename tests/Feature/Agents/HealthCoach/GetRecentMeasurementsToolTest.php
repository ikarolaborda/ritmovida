<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\GetRecentMeasurementsTool;
use App\Models\BodyComposition;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetRecentMeasurementsToolTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_always_includes_the_latest_reading_even_outside_the_window(): void
    {
        $user = User::factory()->create();

        $reading = ScaleReading::factory()->for($user)->create([
            'weight_g' => 80_000,
            'measured_at' => now()->subDays(40),
        ]);
        BodyComposition::factory()->for($user)->create([
            'scale_reading_id' => $reading->id,
            'bmr_kcal' => 1_700,
        ]);

        $tool = (new GetRecentMeasurementsTool($user))();
        $payload = json_decode($tool->handle(), true, 512, JSON_THROW_ON_ERROR);

        // The 14-day window is empty, but the coach still gets current weight/BMR.
        $this->assertSame(0, $payload['count']);
        $this->assertEquals(80.0, $payload['latest']['weight_kg']);
        $this->assertEquals(1_700, $payload['latest']['bmr_kcal']);
    }

    #[Test]
    public function it_never_returns_another_users_reading_as_latest(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        ScaleReading::factory()->for($other)->create([
            'weight_g' => 90_000,
            'measured_at' => now(),
        ]);

        $tool = (new GetRecentMeasurementsTool($user))();
        $payload = json_decode($tool->handle(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertNull($payload['latest']);
        $this->assertSame(0, $payload['count']);
    }
}
