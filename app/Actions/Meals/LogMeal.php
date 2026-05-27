<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use App\Models\Food;
use App\Models\Meal;
use App\Models\MealItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Persist a logged meal and its items, find-or-creating the shared Food catalog
 * entries (keyed on name+brand). Shared by the manual form and the AI estimator.
 */
final class LogMeal
{
    /**
     * @param  list<array<string, mixed>>  $items  each: name, grams, kcal_per_100g, protein_g_per_100g, carbs_g_per_100g, fat_g_per_100g, fiber_g_per_100g
     */
    public function execute(User $user, string $type, ?string $loggedAt, ?string $notes, array $items, ?string $clientGeneratedUuid = null): Meal
    {
        if ($clientGeneratedUuid !== null) {
            $existing = $this->findByClientUuid($user, $clientGeneratedUuid);

            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($user, $type, $loggedAt, $notes, $items, $clientGeneratedUuid): Meal {
                $meal = Meal::query()->create([
                    'user_id' => $user->id,
                    'client_generated_uuid' => $clientGeneratedUuid,
                    'type' => $type,
                    'logged_at' => $loggedAt !== null ? CarbonImmutable::parse($loggedAt) : CarbonImmutable::now(),
                    'notes' => $notes,
                ]);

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

                return $meal->load('items.food');
            });
        } catch (QueryException $exception) {
            // A concurrent replay of the same client_generated_uuid lost the race to the
            // unique index; return the row the winner persisted (idempotent), else rethrow.
            if ($clientGeneratedUuid !== null) {
                $existing = $this->findByClientUuid($user, $clientGeneratedUuid);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    private function findByClientUuid(User $user, string $clientGeneratedUuid): ?Meal
    {
        return Meal::query()
            ->where('user_id', $user->id)
            ->where('client_generated_uuid', $clientGeneratedUuid)
            ->with('items.food')
            ->first();
    }
}
