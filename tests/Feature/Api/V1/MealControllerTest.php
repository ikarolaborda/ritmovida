<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MealControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_meal_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/meals')->assertUnauthorized();
        $this->postJson('/api/v1/meals', [])->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_users_meals_with_calories(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $meal = Meal::factory()->for($user)->create(['type' => 'lunch']);
        $food = Food::factory()->create(['kcal_per_100g' => 200]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 150]);

        $this->getJson('/api/v1/meals')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'lunch')
            ->assertJsonPath('data.0.total_calories', 300)
            ->assertJsonPath('data.0.items.0.calories', 300);
    }

    #[Test]
    public function it_only_lists_the_authenticated_users_meals(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        Meal::factory()->for($other)->create();

        $this->getJson('/api/v1/meals')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_logs_a_meal_and_find_or_creates_the_food(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/meals', [
            'type' => 'breakfast',
            'notes' => 'Quick one',
            'items' => [
                ['name' => 'Oats', 'grams' => 80, 'kcal_per_100g' => 380],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'breakfast')
            ->assertJsonPath('data.total_calories', 304)
            ->assertJsonPath('data.items.0.name', 'Oats');

        $this->assertDatabaseHas('meals', ['user_id' => $user->id, 'type' => 'breakfast']);
        $this->assertDatabaseHas('foods', ['name' => 'Oats', 'kcal_per_100g' => 380]);
    }

    #[Test]
    public function it_rejects_a_meal_with_no_items(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/meals', ['type' => 'dinner', 'items' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('items');
    }
}
