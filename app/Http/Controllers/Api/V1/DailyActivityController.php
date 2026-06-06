<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DailyLogs\IngestDailyActivity;
use App\Http\Requests\Api\V1\StoreDailyActivityRequest;
use Illuminate\Http\JsonResponse;

/**
 * Ingests the gross daily active-energy total (Apple Health "Move") for a date.
 * Separate from /measurements (a point-in-time biometric) because this is a
 * date-scoped daily aggregate; conflating the two would blur their semantics.
 */
final class DailyActivityController
{
    public function __construct(private readonly IngestDailyActivity $ingest) {}

    public function __invoke(StoreDailyActivityRequest $request): JsonResponse
    {
        $log = $this->ingest->execute(
            user: $request->user(),
            loggedOn: $request->validated(StoreDailyActivityRequest::LOGGED_ON),
            activeEnergyKcal: (int) $request->validated(StoreDailyActivityRequest::ACTIVE_ENERGY_KCAL),
        );

        $status = $log->wasRecentlyCreated
            ? JsonResponse::HTTP_CREATED
            : JsonResponse::HTTP_OK;

        return response()->json([
            'data' => [
                'logged_on' => $log->logged_on->toDateString(),
                'active_energy_kcal' => $log->active_energy_kcal,
            ],
        ], $status);
    }
}
