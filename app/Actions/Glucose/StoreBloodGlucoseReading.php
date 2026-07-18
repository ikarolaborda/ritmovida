<?php

declare(strict_types=1);

namespace App\Actions\Glucose;

use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use App\Enums\GlucoseUnitEnum;
use App\Models\BloodGlucoseReading;
use App\Models\User;
use Carbon\CarbonImmutable;

final class StoreBloodGlucoseReading
{
    public function execute(
        User $user,
        string $measuredAt,
        GlucosePeriodEnum $period,
        GlucoseMeasurementContextEnum $measurementContext,
        float $value,
        GlucoseUnitEnum $unit,
        ?string $notes = null,
    ): BloodGlucoseReading {
        $timezone = $user->profile?->timezone ?? config('heartbeat.timezone', 'UTC');
        $measuredAtInUserTimezone = CarbonImmutable::parse($measuredAt, $timezone)->setTimezone($timezone);
        $recordedDate = $measuredAtInUserTimezone->startOfDay();

        return BloodGlucoseReading::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'recorded_date' => $recordedDate,
                'period' => $period->value,
            ],
            [
                'measured_at' => $measuredAtInUserTimezone,
                'measurement_context' => $measurementContext->value,
                'value_mg_dl' => $unit->toMilligramsPerDeciliter($value),
                'source' => 'manual',
                'notes' => $notes,
            ],
        );
    }
}
