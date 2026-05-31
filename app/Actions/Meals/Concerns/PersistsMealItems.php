<?php

declare(strict_types=1);

namespace App\Actions\Meals\Concerns;

use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;

/**
 * Shared item materialization for create (LogMeal) and full-replace edit
 * (UpdateMeal): wipe any existing items and rebuild them from the payload,
 * find-or-creating the shared Food catalog entries keyed on name+brand.
 */
trait PersistsMealItems
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function syncMealItems(Meal $meal, array $items): void
    {
        $meal->items()->delete();

        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $food = Food::query()->firstOrCreate(
                ['name' => $name, 'brand' => ($item['brand'] ?? null) ?: null],
                [
                    'kcal_per_100g' => (int) round((float) ($item['kcal_per_100g'] ?? 0)),
                    'protein_g_per_100g' => round((float) ($item['protein_g_per_100g'] ?? 0), 2),
                    'carbs_g_per_100g' => round((float) ($item['carbs_g_per_100g'] ?? 0), 2),
                    'fat_g_per_100g' => round((float) ($item['fat_g_per_100g'] ?? 0), 2),
                    'fiber_g_per_100g' => round((float) ($item['fiber_g_per_100g'] ?? 0), 2),
                ],
            );

            MealItem::query()->create([
                'meal_id' => $meal->id,
                'food_id' => $food->id,
                'grams' => round((float) ($item['grams'] ?? 0), 2),
            ]);
        }
    }
}
