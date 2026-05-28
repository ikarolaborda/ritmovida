<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Scale\IngestExternalMeasurement;
use App\Enums\ScaleSourceEnum;
use App\Http\Requests\Api\V1\StoreMeasurementRequest;
use App\Http\Resources\Api\V1\ScaleReadingResource;
use Illuminate\Http\JsonResponse;

/**
 * Ingests already-derived body measurements from external stores (HealthKit).
 * Separate from ScaleReadingController so the raw-hex decode path stays the sole
 * authoritative decoder; this only persists pre-derived samples idempotently.
 */
final class MeasurementController
{
    public function __construct(private readonly IngestExternalMeasurement $ingest) {}

    public function store(StoreMeasurementRequest $request): JsonResponse
    {
        $source = ScaleSourceEnum::tryFrom(
            (string) ($request->validated(StoreMeasurementRequest::SOURCE) ?? ScaleSourceEnum::HealthKit->value),
        ) ?? ScaleSourceEnum::HealthKit;

        $reading = $this->ingest->execute(
            user: $request->user(),
            externalUuid: $request->validated(StoreMeasurementRequest::EXTERNAL_UUID),
            measuredAt: $request->validated(StoreMeasurementRequest::MEASURED_AT),
            weightG: (int) $request->validated(StoreMeasurementRequest::WEIGHT_G),
            impedanceOhm: $request->validated(StoreMeasurementRequest::IMPEDANCE_OHM),
            source: $source,
        );

        $status = $reading->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return ScaleReadingResource::make($reading->load('bodyComposition'))
            ->response()
            ->setStatusCode($status);
    }
}
