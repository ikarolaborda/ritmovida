<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Meal;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class MealsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_estimates_a_meal_with_ai_then_logs_it(): void
    {
        config(['prism.providers.openai.api_key' => 'test-key']);
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'items' => [
                    ['name' => 'Oatmeal', 'grams' => 80, 'kcal_per_100g' => 380, 'protein_g_per_100g' => 13, 'carbs_g_per_100g' => 67, 'fat_g_per_100g' => 7, 'fiber_g_per_100g' => 10],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->set('type', 'breakfast')
            ->set('description', 'a bowl of oatmeal')
            ->call('estimate')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('meals', ['user_id' => $user->id, 'type' => 'breakfast']);
        $this->assertDatabaseHas('foods', ['name' => 'Oatmeal', 'kcal_per_100g' => 380]);
        $this->assertDatabaseCount('meal_items', 1);
    }

    #[Test]
    public function it_logs_a_manual_meal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->set('type', 'snack')
            ->call('addItem')
            ->set('items.0.name', 'Banana')
            ->set('items.0.grams', 120)
            ->set('items.0.kcal_per_100g', 89)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('foods', ['name' => 'Banana', 'kcal_per_100g' => 89]);
        $this->assertDatabaseHas('meals', ['user_id' => $user->id, 'type' => 'snack']);
    }

    #[Test]
    public function it_deletes_a_meal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $meal = Meal::factory()->for($user)->create();

        Volt::test('pages.meals.index')->call('deleteMeal', $meal->id);

        $this->assertDatabaseMissing('meals', ['id' => $meal->id]);
    }

    #[Test]
    public function it_cannot_delete_another_users_meal(): void
    {
        $meal = Meal::factory()->for(User::factory())->create();
        $this->actingAs(User::factory()->create());

        $this->expectException(ModelNotFoundException::class);

        Volt::test('pages.meals.index')->call('deleteMeal', $meal->id);
    }

    #[Test]
    public function it_shows_the_free_ai_usage_meter_for_a_free_user(): void
    {
        app()->setLocale('en');
        config(['heartbeat.subscriptions.free.estimations_limit' => 10]);
        $this->actingAs(User::factory()->create());

        Volt::test('pages.meals.index')->assertSee('Free plan usage this month: 0 of 10 AI estimates.');
    }

    #[Test]
    public function it_hides_the_ai_usage_meter_for_an_entitled_user(): void
    {
        app()->setLocale('en');
        $this->actingAs(User::factory()->create(['subscription_comped_at' => now()]));

        Volt::test('pages.meals.index')->assertDontSee('Free plan usage this month:');
    }
}
