<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Meals;

use App\Actions\Meals\LogMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LogMealTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_logs_a_meal_finding_or_creating_foods(): void
    {
        $user = User::factory()->create();

        $item = ['name' => 'Boiled egg', 'grams' => 100, 'kcal_per_100g' => 155, 'protein_g_per_100g' => 13, 'carbs_g_per_100g' => 1.1, 'fat_g_per_100g' => 11, 'fiber_g_per_100g' => 0];

        $meal = app(LogMeal::class)->execute($user, 'lunch', '2026-05-26T12:30', 'post-workout', [$item]);

        $this->assertDatabaseHas('meals', ['user_id' => $user->id, 'type' => 'lunch', 'notes' => 'post-workout']);
        $this->assertDatabaseHas('foods', ['name' => 'Boiled egg', 'kcal_per_100g' => 155]);
        $this->assertDatabaseHas('meal_items', ['meal_id' => $meal->id]);
        $this->assertSame(155, $meal->totalCalories());

        // Logging the same food again reuses the catalog entry (unique name+brand).
        app(LogMeal::class)->execute($user, 'dinner', '2026-05-26T19:00', null, [$item]);
        $this->assertDatabaseCount('foods', 1);
    }

    #[Test]
    public function it_skips_items_with_a_blank_name(): void
    {
        $user = User::factory()->create();

        $meal = app(LogMeal::class)->execute($user, 'snack', '2026-05-26T16:00', null, [
            ['name' => '  ', 'grams' => 50, 'kcal_per_100g' => 200],
        ]);

        $this->assertSame(0, $meal->items()->count());
        $this->assertDatabaseCount('foods', 0);
    }
}
