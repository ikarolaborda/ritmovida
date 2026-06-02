<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Scale\IngestScaleReading;
use App\Enums\ScaleSourceEnum;
use App\Http\Requests\Api\V1\StoreScaleReadingRequest;
use App\Http\Resources\Api\V1\ScaleReadingResource;
use App\Models\ScaleReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ScaleReadingController
{
    public function __construct(private readonly IngestScaleReading $ingest) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['since' => ['nullable', 'date']]);

        $query = $request->user()
            ->scaleReadings()
            ->with('bodyComposition')
            ->limit((int) $request->integer('limit', 30));

        $since = $request->date('since');

        if ($since !== null) {
            // Delta sync: only rows changed after the client's high-water mark, oldest
            // first with a deterministic id tiebreak so same-timestamp rows aren't skipped.
            $query->where('updated_at', '>', $since)
                ->orderBy('updated_at')
                ->orderBy('id');
        } else {
            $query->orderByDesc('measured_at');
        }

        return ScaleReadingResource::collection($query->get());
    }

    public function show(Request $request, ScaleReading $scaleReading): ScaleReadingResource
    {
        // 404 (not 403) for a reading the user doesn't own, so ownership isn't leaked.
        abort_unless($scaleReading->user_id === $request->user()->id, JsonResponse::HTTP_NOT_FOUND);

        return ScaleReadingResource::make($scaleReading->load('bodyComposition'));
    }

    public function store(StoreScaleReadingRequest $request): JsonResponse
    {
        $source = ScaleSourceEnum::tryFrom((string) $request->input('source', ScaleSourceEnum::Sidecar->value))
            ?? ScaleSourceEnum::Sidecar;

        $reading = $this->ingest->execute(
            user: $request->user(),
            payload: $request->validated(),
            source: $source,
        );

        if ($reading === null) {
            // Intermediate, non-stabilized scale frame — accepted off the wire
            // but deliberately not persisted, so the BLE stream can't flood the
            // timeline. The client keeps streaming until a stabilized frame.
            return response()->json(
                ['status' => 'ignored', 'reason' => 'unstable'],
                JsonResponse::HTTP_ACCEPTED,
            );
        }

        $status = $reading->wasRecentlyCreated ?
            JsonResponse::HTTP_CREATED :
            JsonResponse::HTTP_OK;

        return ScaleReadingResource::make($reading->load('bodyComposition'))
            ->response()
            ->setStatusCode($status);
    }
}
