<?php

declare(strict_types=1);

namespace App\Actions\Vitals;

use App\Enums\VitalKindEnum;
use App\Models\User;
use App\Models\VitalReading;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * Ingests an already-derived vital sample (heart rate / blood pressure) from an
 * external store (HealthKit), idempotent on the caller-supplied external_uuid so
 * an anchored re-sync of the same sample never duplicates. Daily HR summaries
 * use a deterministic synthetic external_uuid (hr-summary:<date>) and are
 * re-derivable, so a re-post UPDATES the day's row rather than inserting.
 */
final class IngestVitalReading
{
    /**
     * @param  array<string, mixed>|null  $raw
     */
    public function execute(
        User $user,
        string $externalUuid,
        string $measuredAt,
        VitalKindEnum $kind,
        int $primaryValue,
        ?int $secondaryValue,
        string $source,
        ?array $raw,
    ): VitalReading {
        $attributes = [
            'measured_at' => CarbonImmutable::parse($measuredAt),
            'kind' => $kind->value,
            'primary_value' => $primaryValue,
            'secondary_value' => $kind->requiresSecondary() ? $secondaryValue : null,
            'unit' => $kind->unit(),
            'source' => $source,
            'raw' => $raw,
        ];

        $existing = $this->findByExternalUuid($user, $externalUuid);

        if ($existing !== null) {
            // A re-derivable summary can change as the day fills in; refresh it.
            $existing->fill($attributes)->save();

            return $existing;
        }

        try {
            $reading = VitalReading::query()->create([
                'user_id' => $user->id,
                'external_uuid' => $externalUuid,
                ...$attributes,
            ]);

            $reading->wasRecentlyCreated = true;

            return $reading;
        } catch (QueryException $exception) {
            // A concurrent replay of the same external_uuid lost the race: return
            // the winner's row (idempotent).
            $winner = $this->findByExternalUuid($user, $externalUuid);

            if ($winner !== null) {
                return $winner;
            }

            throw $exception;
        }
    }

    private function findByExternalUuid(User $user, string $externalUuid): ?VitalReading
    {
        return VitalReading::query()
            ->where('user_id', $user->id)
            ->where('external_uuid', $externalUuid)
            ->first();
    }
}
