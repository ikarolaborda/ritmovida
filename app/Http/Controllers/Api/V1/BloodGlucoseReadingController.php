<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Glucose\StoreBloodGlucoseReading;
use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use App\Enums\GlucoseUnitEnum;
use App\Http\Requests\Api\V1\StoreBloodGlucoseReadingRequest;
use App\Http\Resources\Api\V1\BloodGlucoseReadingResource;
use App\Models\BloodGlucoseReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class BloodGlucoseReadingController
{
    public function __construct(private readonly StoreBloodGlucoseReading $storeReading) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $days = max(1, min(365, (int) $request->query('days', '30')));

        $readings = BloodGlucoseReading::query()
            ->where('user_id', $request->user()->id)
            ->where('measured_at', '>=', now()->subDays($days))
            ->when(
                in_array($request->query('period'), array_column(GlucosePeriodEnum::cases(), 'value'), true),
                fn ($query) => $query->where('period', $request->query('period')),
            )
            ->orderByDesc('measured_at')
            ->limit(730)
            ->get();

        return BloodGlucoseReadingResource::collection($readings);
    }

    public function store(StoreBloodGlucoseReadingRequest $request): JsonResponse
    {
        if (! $request->user()->profile?->is_diabetic) {
            throw ValidationException::withMessages([
                'profile' => 'Enable diabetes tracking and select a diabetes type in your profile first.',
            ]);
        }

        $reading = $this->storeReading->execute(
            user: $request->user(),
            measuredAt: (string) $request->validated(StoreBloodGlucoseReadingRequest::MEASURED_AT),
            period: GlucosePeriodEnum::from($request->validated(StoreBloodGlucoseReadingRequest::PERIOD)),
            measurementContext: GlucoseMeasurementContextEnum::from(
                $request->validated(StoreBloodGlucoseReadingRequest::MEASUREMENT_CONTEXT)
                    ?? GlucoseMeasurementContextEnum::Unspecified->value,
            ),
            value: (float) $request->validated(StoreBloodGlucoseReadingRequest::VALUE),
            unit: GlucoseUnitEnum::from(
                $request->validated(StoreBloodGlucoseReadingRequest::UNIT)
                    ?? GlucoseUnitEnum::MilligramsPerDeciliter->value,
            ),
            notes: $request->validated(StoreBloodGlucoseReadingRequest::NOTES),
        );

        $status = $reading->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return BloodGlucoseReadingResource::make($reading)
            ->response()
            ->setStatusCode($status);
    }
}
