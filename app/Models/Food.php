<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\FoodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'brand',
    'kcal_per_100g',
    'protein_g_per_100g',
    'carbs_g_per_100g',
    'fat_g_per_100g',
    'fiber_g_per_100g',
])]
class Food extends Model
{
    /** @use HasFactory<FoodFactory> */
    use HasFactory;

    protected $table = 'foods';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kcal_per_100g' => 'integer',
            'protein_g_per_100g' => 'decimal:2',
            'carbs_g_per_100g' => 'decimal:2',
            'fat_g_per_100g' => 'decimal:2',
            'fiber_g_per_100g' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<MealItem, $this>
     */
    public function mealItems(): HasMany
    {
        return $this->hasMany(MealItem::class);
    }
}
