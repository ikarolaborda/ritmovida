<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meals\LogMeal;
use App\Actions\Meals\UpdateMeal;
use App\Http\Controllers\Api\V1\Concerns\FiltersByDay;
use App\Http\Requests\Api\V1\StoreMealRequest;
use App\Http\Resources\Api\V1\MealResource;
use App\Models\Meal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class MealController
{
    use FiltersByDay;

    public function __construct(
        private readonly LogMeal $logMeal,
        private readonly UpdateMeal $updateMeal,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'since' => ['nullable', 'date'],
            'date' => ['nullable', 'date'],
        ]);

        $query = $request->user()
            ->meals()
            ->with('items.food')
            ->limit((int) $request->integer('limit', 30));

        $date = $request->date('date');
        $since = $request->date('since');

        if ($date !== null) {
            // Day selector: only the chosen day, newest first within it.
            $this->applyDayWindow($query, $date, 'logged_at');
            $query->orderByDesc('logged_at');
        } elseif ($since !== null) {
            // Delta sync: only rows changed after the client's high-water mark, oldest
            // first with a deterministic id tiebreak so same-timestamp rows aren't skipped.
            $query->where('updated_at', '>', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByDesc('logged_at');
        }

        return MealResource::collection($query->get());
    }

    public function store(StoreMealRequest $request): JsonResponse
    {
        $meal = $this->logMeal->execute(
            user: $request->user(),
            type: $request->validated(StoreMealRequest::TYPE),
            loggedAt: $request->validated(StoreMealRequest::LOGGED_AT),
            notes: $request->validated(StoreMealRequest::NOTES),
            items: $request->validated(StoreMealRequest::ITEMS),
            clientGeneratedUuid: $request->validated(StoreMealRequest::CLIENT_GENERATED_UUID),
        );

        $status = $meal->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return MealResource::make($meal->load('items.food'))
            ->response()
            ->setStatusCode($status);
    }

    public function update(StoreMealRequest $request, Meal $meal): MealResource
    {
        $this->authorizeOwnership($request, $meal);

        $updated = $this->updateMeal->execute(
            meal: $meal,
            type: $request->validated(StoreMealRequest::TYPE),
            loggedAt: $request->validated(StoreMealRequest::LOGGED_AT),
            notes: $request->validated(StoreMealRequest::NOTES),
            items: $request->validated(StoreMealRequest::ITEMS),
        );

        return MealResource::make($updated);
    }

    public function destroy(Request $request, Meal $meal): Response
    {
        $this->authorizeOwnership($request, $meal);

        $meal->delete();

        return response()->noContent();
    }

    /**
     * 404 (not 403) for a meal the user doesn't own, so ownership isn't leaked —
     * the same convention as the other resource controllers.
     */
    private function authorizeOwnership(Request $request, Meal $meal): void
    {
        abort_unless($meal->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);
    }
}
