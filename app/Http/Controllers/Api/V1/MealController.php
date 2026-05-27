<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meals\LogMeal;
use App\Http\Requests\Api\V1\StoreMealRequest;
use App\Http\Resources\Api\V1\MealResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MealController
{
    public function __construct(private readonly LogMeal $logMeal) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['since' => ['nullable', 'date']]);

        $query = $request->user()
            ->meals()
            ->with('items.food')
            ->limit((int) $request->integer('limit', 30));

        $since = $request->date('since');

        if ($since !== null) {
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
}
