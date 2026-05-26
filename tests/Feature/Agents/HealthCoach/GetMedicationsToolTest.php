<?php

declare(strict_types=1);

namespace Tests\Feature\Agents\HealthCoach;

use App\Agents\HealthCoach\Tools\GetMedicationsTool;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetMedicationsToolTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_only_the_users_active_medications(): void
    {
        $user = User::factory()->create();
        Medication::factory()->for($user)->create(['name' => 'Levothyroxine', 'active' => true]);
        Medication::factory()->for($user)->inactive()->create(['name' => 'Old Pill']);
        Medication::factory()->create(['name' => 'Someone Elses']);

        $tool = (new GetMedicationsTool($user))();

        $this->assertSame('get_medications', $tool->name());

        $payload = json_decode($tool->handle(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $payload['count']);
        $this->assertSame('Levothyroxine', $payload['medications'][0]['name']);
    }
}
