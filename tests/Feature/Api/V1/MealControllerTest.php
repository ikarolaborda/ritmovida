<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
        $food = Food::factory()->create([
            'kcal_per_100g' => 200,
            'protein_g_per_100g' => 25.5,
            'carbs_g_per_100g' => 10,
            'fat_g_per_100g' => 5,
            'fiber_g_per_100g' => 2,
        ]);
        MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 150]);

        $this->getJson('/api/v1/meals')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'lunch')
            ->assertJsonPath('data.0.total_calories', 300)
            ->assertJsonPath('data.0.items.0.calories', 300)
            ->assertJsonPath('data.0.items.0.protein_g_per_100g', 25.5)
            // Whole-number floats can serialize as JSON ints; compare numerically.
            ->assertJsonPath('data.0.items.0.carbs_g_per_100g', fn ($v): bool => (float) $v === 10.0)
            ->assertJsonPath('data.0.items.0.fat_g_per_100g', fn ($v): bool => (float) $v === 5.0)
            ->assertJsonPath('data.0.items.0.fiber_g_per_100g', fn ($v): bool => (float) $v === 2.0);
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
                ['name' => 'Oats', 'grams' => 80, 'kcal_per_100g' => 380, 'protein_g_per_100g' => 13.5, 'carbs_g_per_100g' => 60, 'fat_g_per_100g' => 7, 'fiber_g_per_100g' => 10],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'breakfast')
            ->assertJsonPath('data.total_calories', 304)
            ->assertJsonPath('data.items.0.name', 'Oats')
            ->assertJsonPath('data.items.0.protein_g_per_100g', 13.5);

        $this->assertDatabaseHas('meals', ['user_id' => $user->id, 'type' => 'breakfast']);
        $this->assertDatabaseHas('foods', ['name' => 'Oats', 'kcal_per_100g' => 380, 'protein_g_per_100g' => 13.5]);
    }

    #[Test]
    public function matching_food_names_preserve_each_members_nutrition_and_prior_meals(): void
    {
        $food = Food::factory()->create([
            'name' => 'Banana', 'brand' => null, 'kcal_per_100g' => 89,
            'protein_g_per_100g' => 1.1, 'fat_g_per_100g' => 0.3,
        ]);
        $older = MealItem::factory()->create(['food_id' => $food->id, 'grams' => 100]);
        $this->assertNull($older->nutrition_snapshot);

        Sanctum::actingAs(User::factory()->create());
        $entry = ['name' => 'Banana', 'grams' => 150, 'kcal_per_100g' => 88, 'protein_g_per_100g' => 0];
        $meal = $this->postJson('/api/v1/meals', ['type' => 'breakfast', 'items' => [$entry]])
            ->assertCreated()
            ->assertJsonPath('data.total_calories', 132)
            ->assertJsonPath('data.items.0.protein_g_per_100g', 0)
            ->assertJsonPath('data.items.0.fat_g_per_100g', 0.3)
            ->json('data.id');

        $entry['kcal_per_100g'] = 92;
        $this->putJson('/api/v1/meals/'.$meal, ['type' => 'breakfast', 'items' => [$entry]])
            ->assertOk()->assertJsonPath('data.total_calories', 138);
        $this->assertDatabaseCount('foods', 1);
        $this->assertSame(89, $food->refresh()->kcal_per_100g);
        $this->assertSame(89.0, $older->refresh()->calories());

        $food->update(['fat_g_per_100g' => 2]);
        $this->getJson('/api/v1/meals')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.items.0.kcal_per_100g', 92)
            ->assertJsonPath('data.0.items.0.fat_g_per_100g', 0.3);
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

    #[Test]
    public function it_replays_a_meal_with_the_same_client_uuid_without_duplicating(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $uuid = (string) Str::uuid();

        $payload = [
            'client_generated_uuid' => $uuid,
            'type' => 'lunch',
            'items' => [['name' => 'Rice', 'grams' => 100, 'kcal_per_100g' => 130]],
        ];

        $created = $this->postJson('/api/v1/meals', $payload)
            ->assertCreated()
            ->assertJsonPath('data.client_generated_uuid', $uuid);

        $id = $created->json('data.id');

        $this->postJson('/api/v1/meals', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.client_generated_uuid', $uuid);

        $this->assertSame(1, Meal::query()->where('client_generated_uuid', $uuid)->count());
    }

    #[Test]
    public function it_returns_only_meals_changed_after_the_since_cursor(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $stale = Meal::factory()->for($user)->create();
        $fresh = Meal::factory()->for($user)->create();

        Meal::query()->whereKey($stale->id)->update(['updated_at' => now()->subDays(2)]);
        Meal::query()->whereKey($fresh->id)->update(['updated_at' => now()->subMinutes(5)]);

        $cursor = now()->subDay()->toIso8601String();

        $this->getJson('/api/v1/meals?since='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $fresh->id)
            ->assertJsonPath('data.0.updated_at', fn (?string $value): bool => $value !== null);
    }

    #[Test]
    public function it_returns_only_meals_logged_on_the_selected_day(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $today = Meal::factory()->for($user)->create(['logged_at' => '2026-05-31 12:00:00']);
        Meal::factory()->for($user)->create(['logged_at' => '2026-05-30 12:00:00']);
        Meal::factory()->for($user)->create(['logged_at' => '2026-06-01 12:00:00']);

        $this->getJson('/api/v1/meals?date=2026-05-31')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $today->id);
    }

    #[Test]
    public function it_updates_a_meal_and_replaces_its_items(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $meal = Meal::factory()->for($user)->create(['type' => 'lunch']);
        $food = Food::factory()->create(['kcal_per_100g' => 200]);
        $staleItem = MealItem::factory()->create(['meal_id' => $meal->id, 'food_id' => $food->id, 'grams' => 150]);

        $this->putJson('/api/v1/meals/'.$meal->id, [
            'type' => 'dinner',
            'notes' => 'Edited',
            'items' => [
                ['name' => 'Salmon', 'grams' => 200, 'kcal_per_100g' => 208],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.type', 'dinner')
            ->assertJsonPath('data.notes', 'Edited')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.name', 'Salmon');

        $this->assertDatabaseMissing('meal_items', ['id' => $staleItem->id]);
        $this->assertDatabaseHas('meals', ['id' => $meal->id, 'type' => 'dinner', 'notes' => 'Edited']);
        $this->assertSame(1, $meal->fresh()->items()->count());
    }

    #[Test]
    public function it_does_not_update_another_users_meal(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $meal = Meal::factory()->for($other)->create();

        $this->putJson('/api/v1/meals/'.$meal->id, [
            'type' => 'dinner',
            'items' => [['name' => 'X', 'grams' => 10, 'kcal_per_100g' => 100]],
        ])->assertNotFound();
    }

    #[Test]
    public function it_deletes_a_meal(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $meal = Meal::factory()->for($user)->create();

        $this->deleteJson('/api/v1/meals/'.$meal->id)->assertNoContent();

        $this->assertDatabaseMissing('meals', ['id' => $meal->id]);
    }

    #[Test]
    public function it_does_not_delete_another_users_meal(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $meal = Meal::factory()->for($other)->create();

        $this->deleteJson('/api/v1/meals/'.$meal->id)->assertNotFound();

        $this->assertDatabaseHas('meals', ['id' => $meal->id]);
    }
}
