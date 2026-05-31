<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use App\Actions\Meals\Concerns\PersistsMealItems;
use App\Models\Meal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Full-replace edit of a logged meal: overwrite the meal fields and rebuild its
 * items from the payload. A meal is a small, self-contained log, so the client
 * always sends the complete desired state rather than a partial patch.
 */
final class UpdateMeal
{
    use PersistsMealItems;

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function execute(Meal $meal, string $type, ?string $loggedAt, ?string $notes, array $items): Meal
    {
        return DB::transaction(function () use ($meal, $type, $loggedAt, $notes, $items): Meal {
            $meal->forceFill([
                'type' => $type,
                'logged_at' => $loggedAt !== null ? CarbonImmutable::parse($loggedAt) : $meal->logged_at,
                'notes' => $notes,
            ])->save();

            $this->syncMealItems($meal, $items);

            return $meal->load('items.food');
        });
    }
}
