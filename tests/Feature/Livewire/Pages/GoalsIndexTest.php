<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Goal;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GoalsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.goals.index')
            ->call('newGoal')
            ->set('type', 'weight')
            ->set('targetValue', '75')
            ->set('period', 'monthly')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('goals', ['user_id' => $user->id, 'type' => 'weight', 'status' => 'active']);
    }

    #[Test]
    public function it_rejects_a_second_active_goal_of_the_same_type(): void
    {
        $user = User::factory()->create();
        Goal::factory()->for($user)->create(['type' => 'weight', 'status' => 'active']);
        $this->actingAs($user);

        Volt::test('pages.goals.index')
            ->call('newGoal')
            ->set('type', 'weight')
            ->set('targetValue', '70')
            ->call('save')
            ->assertHasErrors('type');

        $this->assertSame(1, Goal::query()->where('type', 'weight')->count());
    }

    #[Test]
    public function it_deletes_a_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $goal = Goal::factory()->for($user)->create();

        Volt::test('pages.goals.index')->call('delete', $goal->id);

        $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
    }

    #[Test]
    public function it_cannot_delete_another_users_goal(): void
    {
        $goal = Goal::factory()->for(User::factory())->create();
        $this->actingAs(User::factory()->create());

        $this->expectException(ModelNotFoundException::class);

        Volt::test('pages.goals.index')->call('delete', $goal->id);
    }
}
