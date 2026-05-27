<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ScaleReadingShowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_requires_authentication(): void
    {
        $reading = ScaleReading::factory()->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)->assertUnauthorized();
    }

    #[Test]
    public function the_owner_can_view_a_reading(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($user)->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)
            ->assertOk()
            ->assertJsonPath('data.id', $reading->id);
    }

    #[Test]
    public function a_non_owner_gets_not_found(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $reading = ScaleReading::factory()->for($other)->create();

        $this->getJson('/api/v1/scale-readings/'.$reading->id)->assertNotFound();
    }
}
