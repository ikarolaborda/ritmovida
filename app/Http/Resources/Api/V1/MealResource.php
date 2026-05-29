<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Meal;
use App\Models\MealItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Meal
 */
class MealResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_generated_uuid' => $this->client_generated_uuid,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'type' => $this->type?->value,
            'logged_at' => $this->logged_at?->toIso8601String(),
            'notes' => $this->notes,
            'total_calories' => $this->totalCalories(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (MealItem $item): array => [
                'id' => $item->id,
                'name' => $item->food?->name,
                'brand' => $item->food?->brand,
                // grams is a decimal cast (string); emit a JSON number for typed clients.
                'grams' => (float) $item->grams,
                'kcal_per_100g' => $item->food?->kcal_per_100g,
                'calories' => $item->calories(),
                // Per-100g macros (decimal casts -> JSON numbers); clients scale by grams.
                'protein_g_per_100g' => (float) ($item->food?->protein_g_per_100g ?? 0),
                'carbs_g_per_100g' => (float) ($item->food?->carbs_g_per_100g ?? 0),
                'fat_g_per_100g' => (float) ($item->food?->fat_g_per_100g ?? 0),
                'fiber_g_per_100g' => (float) ($item->food?->fiber_g_per_100g ?? 0),
            ])),
        ];
    }
}
