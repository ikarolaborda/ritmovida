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
        $meals = $request->user()
            ->meals()
            ->with('items.food')
            ->orderByDesc('logged_at')
            ->limit((int) $request->integer('limit', 30))
            ->get();

        return MealResource::collection($meals);
    }

    public function store(StoreMealRequest $request): JsonResponse
    {
        $meal = $this->logMeal->execute(
            user: $request->user(),
            type: $request->validated(StoreMealRequest::TYPE),
            loggedAt: $request->validated(StoreMealRequest::LOGGED_AT),
            notes: $request->validated(StoreMealRequest::NOTES),
            items: $request->validated(StoreMealRequest::ITEMS),
        );

        return MealResource::make($meal->load('items.food'))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
