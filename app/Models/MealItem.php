<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MealItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'meal_id',
    'food_id',
    'grams',
    'nutrition_snapshot',
])]
class MealItem extends Model
{
    /** @use HasFactory<MealItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grams' => 'decimal:2',
            'nutrition_snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Meal, $this>
     */
    public function meal(): BelongsTo
    {
        return $this->belongsTo(Meal::class);
    }

    /**
     * @return BelongsTo<Food, $this>
     */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /**
     * Keep explicit zeroes. Only missing values inherit the catalog defaults.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, int|float>
     */
    public static function normalizeNutrition(array $values, ?Food $defaults = null): array
    {
        return [
            'kcal_per_100g' => (int) round((float) ($values['kcal_per_100g'] ?? $defaults?->kcal_per_100g ?? 0)),
            'protein_g_per_100g' => round((float) ($values['protein_g_per_100g'] ?? $defaults?->protein_g_per_100g ?? 0), 2),
            'carbs_g_per_100g' => round((float) ($values['carbs_g_per_100g'] ?? $defaults?->carbs_g_per_100g ?? 0), 2),
            'fat_g_per_100g' => round((float) ($values['fat_g_per_100g'] ?? $defaults?->fat_g_per_100g ?? 0), 2),
            'fiber_g_per_100g' => round((float) ($values['fiber_g_per_100g'] ?? $defaults?->fiber_g_per_100g ?? 0), 2),
        ];
    }

    /** @return array<string, int|float> */
    public function nutritionPer100g(): array
    {
        return $this->nutrition_snapshot ?? self::normalizeNutrition([], $this->food);
    }

    public static function portionCalories(float $grams, float $kcalPer100g): float
    {
        return round(round($grams, 2) / 100 * round($kcalPer100g), 1);
    }

    public function calories(): float
    {
        return self::portionCalories((float) $this->grams, $this->nutritionPer100g()['kcal_per_100g']);
    }
}
