<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Exercise;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class WorkoutsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_suggests_a_workout_with_ai_then_logs_it(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);
        $exercise = Exercise::factory()->create(['name' => 'Running (6 mph)', 'met' => 9.8]);
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['exercise_name' => 'treadmill run', 'category' => 'cardio', 'duration_min' => 30, 'reps' => 0, 'rationale' => 'cardio base'],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.workouts.index')
            ->set('focus', '30 min cardio')
            ->call('suggest')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('workouts', ['user_id' => $user->id]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $exercise->id]);
    }

    #[Test]
    public function it_logs_a_manual_workout(): void
    {
        $exercise = Exercise::factory()->create(['met' => 6.0]);
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.workouts.index')
            ->call('addRow')
            ->set('rows.0.exercise_id', $exercise->id)
            ->set('rows.0.minutes', 20)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('workouts', ['user_id' => $user->id]);
        $this->assertDatabaseHas('workout_sets', ['exercise_id' => $exercise->id, 'duration_s' => 1200]);
    }

    #[Test]
    public function it_requires_an_exercise_for_every_row(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.workouts.index')
            ->call('addRow')
            ->set('rows.0.minutes', 20)
            ->call('save')
            ->assertHasErrors(['rows.0.exercise_id']);

        $this->assertDatabaseCount('workouts', 0);
    }

    #[Test]
    public function it_deletes_a_workout(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workout = Workout::factory()->for($user)->create();

        Volt::test('pages.workouts.index')->call('deleteWorkout', $workout->id);

        $this->assertDatabaseMissing('workouts', ['id' => $workout->id]);
    }

    #[Test]
    public function it_cannot_delete_another_users_workout(): void
    {
        $workout = Workout::factory()->for(User::factory())->create();
        $this->actingAs(User::factory()->create());

        $this->expectException(ModelNotFoundException::class);

        Volt::test('pages.workouts.index')->call('deleteWorkout', $workout->id);
    }

    #[Test]
    public function it_shows_the_free_ai_usage_meter_for_a_free_user(): void
    {
        app()->setLocale('en');
        config(['heartbeat.subscriptions.free.estimations_limit' => 10]);
        $this->actingAs(User::factory()->create());

        Volt::test('pages.workouts.index')->assertSee('Free plan usage this month: 0 of 10 AI estimates.');
    }

    #[Test]
    public function it_hides_the_ai_usage_meter_for_an_entitled_user(): void
    {
        app()->setLocale('en');
        $this->actingAs(User::factory()->create(['subscription_comped_at' => now()]));

        Volt::test('pages.workouts.index')->assertDontSee('Free plan usage this month:');
    }
}
