<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\GoalStatusEnum;
use App\Http\Requests\Api\V1\StoreGoalRequest;
use App\Http\Requests\Api\V1\UpdateGoalRequest;
use App\Http\Resources\Api\V1\GoalResource;
use App\Models\Goal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class GoalController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(GoalStatusEnum::class)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $goals = $request->user()
            ->goals()
            ->when(
                $request->filled('status'),
                fn ($query) => $query->where('status', $request->string('status')->value()),
            )
            // Active goals first, then most recently started — matches the web list.
            ->orderByRaw("status = 'active' desc")
            ->orderByDesc('starts_on')
            ->limit((int) $request->integer('limit', 50))
            ->get();

        return GoalResource::collection($goals);
    }

    public function store(StoreGoalRequest $request): JsonResponse
    {
        $goal = new Goal;

        $goal->forceFill([
            'user_id' => $request->user()->id,
            ...$request->validated(),
            'ends_on' => $request->validated(StoreGoalRequest::ENDS_ON) ?: null,
        ])->save();

        return GoalResource::make($goal)
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(UpdateGoalRequest $request, Goal $goal): GoalResource
    {
        $this->authorizeOwnership($request, $goal);

        $goal->forceFill([
            ...$request->validated(),
            'ends_on' => $request->validated(UpdateGoalRequest::ENDS_ON) ?: null,
        ])->save();

        return GoalResource::make($goal);
    }

    public function destroy(Request $request, Goal $goal): Response
    {
        $this->authorizeOwnership($request, $goal);

        $goal->delete();

        return response()->noContent();
    }

    /**
     * 404 (not 403) for a goal the user doesn't own, so ownership isn't leaked —
     * the same convention as ScaleReadingController@show.
     */
    private function authorizeOwnership(Request $request, Goal $goal): void
    {
        abort_unless($goal->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);
    }
}
