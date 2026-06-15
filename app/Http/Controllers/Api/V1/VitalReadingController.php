<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Vitals\IngestVitalReading;
use App\Enums\VitalKindEnum;
use App\Http\Requests\Api\V1\StoreVitalReadingRequest;
use App\Http\Resources\Api\V1\VitalReadingResource;
use App\Models\VitalReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Ingests and serves derived vital samples (heart rate, blood pressure) from
 * HealthKit. Store is idempotent on external_uuid; the read is bounded (kind +
 * window + limit) so the dashboard and coach never pull an unbounded history.
 */
final class VitalReadingController
{
    public function __construct(private readonly IngestVitalReading $ingest) {}

    public function store(StoreVitalReadingRequest $request): JsonResponse
    {
        $kind = VitalKindEnum::from($request->validated(StoreVitalReadingRequest::KIND));

        $secondary = $request->validated(StoreVitalReadingRequest::SECONDARY_VALUE);

        $reading = $this->ingest->execute(
            user: $request->user(),
            externalUuid: (string) $request->validated(StoreVitalReadingRequest::EXTERNAL_UUID),
            measuredAt: (string) $request->validated(StoreVitalReadingRequest::MEASURED_AT),
            kind: $kind,
            primaryValue: (int) $request->validated(StoreVitalReadingRequest::PRIMARY_VALUE),
            secondaryValue: $secondary !== null ? (int) $secondary : null,
            source: (string) ($request->validated(StoreVitalReadingRequest::SOURCE) ?? 'healthkit'),
            raw: $request->validated(StoreVitalReadingRequest::RAW),
        );

        $status = $reading->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return VitalReadingResource::make($reading)
            ->response()
            ->setStatusCode($status);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $days = max(1, min(365, (int) $request->query('days', '30')));
        $limit = max(1, min(500, (int) $request->query('limit', '200')));

        $readings = VitalReading::query()
            ->where('user_id', $request->user()->id)
            ->where('measured_at', '>=', now()->subDays($days))
            ->when(
                $request->query('kind') !== null,
                fn ($query) => $query->where('kind', (string) $request->query('kind')),
            )
            ->orderByDesc('measured_at')
            ->limit($limit)
            ->get();

        return VitalReadingResource::collection($readings);
    }
}
