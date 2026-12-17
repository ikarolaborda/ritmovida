<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Agents\HealthCoach\Tools\GetMealSummaryTool;
use App\Models\Food;
use App\Models\Meal;
use App\Models\User;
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
    public function daily_totals_use_the_members_label_on_every_screen(): void
    {
        Food::factory()->create(['name' => 'Banana', 'brand' => null, 'kcal_per_100g' => 89]);
        $user = User::factory()->create(['locale' => 'en']);
        $this->actingAs($user);

        Volt::test('pages.meals.index')
            ->call('addItem')
            ->set('items.0.name', 'Banana')
            ->set('items.0.grams', 150)
            ->set('items.0.kcal_per_100g', 88)
            ->set('items.0.protein_g_per_100g', 3.5)
            ->assertSee('132 kcal')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('132 kcal')
            ->assertSee('5.3');

        $this->get('/dashboard')->assertOk()->assertSee('132 kcal');
        $this->get('/history')->assertOk()->assertSee('132 kcal');
        $summary = json_decode((new GetMealSummaryTool($user))()->handle(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(132, $summary['days'][0]['kcal']);
        $this->assertSame(5.3, $summary['days'][0]['protein_g']);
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

        Volt::test('pages.meals.index')
            ->call('deleteMeal', $meal->id)
            ->assertNotFound();

        $this->assertModelExists($meal);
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
