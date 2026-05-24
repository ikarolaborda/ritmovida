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

    public function calories(): float
    {
        return round(((float) $this->grams / 100.0) * (int) $this->food->kcal_per_100g, 1);
    }
}
