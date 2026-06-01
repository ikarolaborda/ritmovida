<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Coach;

use App\Models\CoachMemory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CoachMemoryControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_lists_only_the_authenticated_users_memories(): void
    {
        $user = User::factory()->create();
        CoachMemory::factory()->for($user)->create(['content' => 'mine']);
        CoachMemory::factory()->for(User::factory()->create())->create(['content' => 'someone elses']);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/coach/memories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'mine');
    }

    #[Test]
    public function it_hard_deletes_the_users_own_memory(): void
    {
        $user = User::factory()->create();
        $memory = CoachMemory::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->deleteJson("/api/v1/coach/memories/{$memory->id}")->assertNoContent();

        $this->assertDatabaseMissing('coach_memories', ['id' => $memory->id]);
    }

    #[Test]
    public function it_forbids_deleting_another_users_memory(): void
    {
        $memory = CoachMemory::factory()->for(User::factory()->create())->create();
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/v1/coach/memories/{$memory->id}")->assertForbidden();

        $this->assertDatabaseHas('coach_memories', ['id' => $memory->id]);
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->getJson('/api/v1/coach/memories')->assertUnauthorized();
    }
}
