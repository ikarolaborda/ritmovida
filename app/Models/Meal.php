<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MealTypeEnum;
use Database\Factories\MealFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'client_generated_uuid',
    'type',
    'logged_at',
    'notes',
])]
class Meal extends Model
{
    /** @use HasFactory<MealFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => MealTypeEnum::class,
            'logged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<MealItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MealItem::class);
    }

    public function totalCalories(): int
    {
        return (int) $this->items->sum(fn (MealItem $item): float => $item->calories());
    }

    /** @return array{kcal: int, protein_g: float, carbs_g: float, fat_g: float, fiber_g: float} */
    public function nutritionTotals(): array
    {
        $totals = ['kcal' => $this->totalCalories(), 'protein_g' => 0.0, 'carbs_g' => 0.0, 'fat_g' => 0.0, 'fiber_g' => 0.0];

        foreach ($this->items as $item) {
            $nutrition = $item->nutritionPer100g();
            $factor = (float) $item->grams / 100;
            foreach (['protein_g', 'carbs_g', 'fat_g', 'fiber_g'] as $nutrient) {
                $totals[$nutrient] += $nutrition[$nutrient.'_per_100g'] * $factor;
            }
        }

        return $totals;
    }
}
