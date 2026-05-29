<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Goal;
use App\Models\ScaleReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GoalControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_goal_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/goals')->assertUnauthorized();
        $this->postJson('/api/v1/goals', [])->assertUnauthorized();
        $this->putJson('/api/v1/goals/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/goals/1')->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_users_goals_active_first_with_live_progress(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        ScaleReading::factory()->for($user)->create(['weight_g' => 80_000, 'measured_at' => now()]);

        Goal::factory()->for($user)->create([
            'type' => 'steps',
            'status' => 'abandoned',
            'starts_on' => now()->subDays(10)->toDateString(),
        ]);
        Goal::factory()->for($user)->create([
            'type' => 'weight',
            'target_value' => 75,
            'status' => 'active',
            'starts_on' => now()->subDays(2)->toDateString(),
        ]);

        $this->getJson('/api/v1/goals')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            // Active goal sorts first.
            ->assertJsonPath('data.0.type', 'weight')
            ->assertJsonPath('data.0.status', 'active')
            // decimal:2 serializes as a string unless cast; assert numeric.
            ->assertJsonPath('data.0.target_value', fn ($v): bool => (float) $v === 75.0)
            ->assertJsonPath('data.0.progress.current_value', fn ($v): bool => (float) $v === 80.0)
            ->assertJsonPath('data.0.progress.direction', 'lower_is_better')
            ->assertJsonPath('data.0.progress.achieved', false);
    }

    #[Test]
    public function it_only_lists_the_authenticated_users_goals(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        Goal::factory()->for($other)->create();

        $this->getJson('/api/v1/goals')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_filters_the_list_by_status(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Goal::factory()->for($user)->create(['type' => 'weight', 'status' => 'active']);
        Goal::factory()->for($user)->create(['type' => 'steps', 'status' => 'achieved']);

        $this->getJson('/api/v1/goals?status=achieved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'achieved');
    }

    #[Test]
    public function it_creates_a_goal(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/goals', [
            'type' => 'steps',
            'target_value' => 10000,
            'period' => 'daily',
            'starts_on' => now()->toDateString(),
            'status' => 'active',
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'steps')
            ->assertJsonPath('data.target_value', fn ($v): bool => (float) $v === 10000.0)
            ->assertJsonPath('data.progress.direction', 'higher_is_better');

        $this->assertDatabaseHas('goals', [
            'user_id' => $user->id,
            'type' => 'steps',
            'status' => 'active',
        ]);
    }

    #[Test]
    public function it_rejects_a_second_active_goal_of_the_same_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Goal::factory()->for($user)->create(['type' => 'weight', 'status' => 'active']);

        $this->postJson('/api/v1/goals', [
            'type' => 'weight',
            'target_value' => 70,
            'period' => 'weekly',
            'starts_on' => now()->toDateString(),
            'status' => 'active',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('type');
    }

    #[Test]
    public function it_allows_a_second_goal_of_the_same_type_when_not_active(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Goal::factory()->for($user)->create(['type' => 'weight', 'status' => 'active']);

        $this->postJson('/api/v1/goals', [
            'type' => 'weight',
            'target_value' => 70,
            'period' => 'weekly',
            'starts_on' => now()->toDateString(),
            'status' => 'achieved',
        ])->assertCreated();
    }

    #[Test]
    public function it_rejects_an_end_date_before_the_start_date(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/goals', [
            'type' => 'steps',
            'target_value' => 10000,
            'period' => 'custom',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->subDay()->toDateString(),
            'status' => 'active',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('ends_on');
    }

    #[Test]
    public function it_updates_an_active_goal_keeping_it_active_without_a_clash(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $goal = Goal::factory()->for($user)->create([
            'type' => 'weight',
            'target_value' => 80,
            'status' => 'active',
        ]);

        $this->putJson('/api/v1/goals/'.$goal->id, [
            'type' => 'weight',
            'target_value' => 72,
            'period' => 'monthly',
            'starts_on' => $goal->starts_on->toDateString(),
            'status' => 'active',
        ])
            ->assertOk()
            ->assertJsonPath('data.target_value', fn ($v): bool => (float) $v === 72.0)
            ->assertJsonPath('data.period', 'monthly');

        $this->assertDatabaseHas('goals', ['id' => $goal->id, 'period' => 'monthly']);
    }

    #[Test]
    public function it_does_not_let_a_user_update_another_users_goal(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $goal = Goal::factory()->for($other)->create(['type' => 'weight']);

        $this->putJson('/api/v1/goals/'.$goal->id, [
            'type' => 'weight',
            'target_value' => 72,
            'period' => 'weekly',
            'starts_on' => now()->toDateString(),
            'status' => 'active',
        ])->assertNotFound();
    }

    #[Test]
    public function it_deletes_a_goal(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $goal = Goal::factory()->for($user)->create();

        $this->deleteJson('/api/v1/goals/'.$goal->id)->assertNoContent();

        $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
    }

    #[Test]
    public function it_does_not_let_a_user_delete_another_users_goal(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $goal = Goal::factory()->for($other)->create();

        $this->deleteJson('/api/v1/goals/'.$goal->id)->assertNotFound();

        $this->assertDatabaseHas('goals', ['id' => $goal->id]);
    }
}
