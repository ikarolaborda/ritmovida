<?php

declare(strict_types=1);

namespace App\Actions\Scale;

use App\Enums\ScaleSourceEnum;
use App\Models\ScaleReading;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Ingests an already-DERIVED body measurement from an external store (e.g.
 * HealthKit), keyed for idempotency on the caller-supplied external_uuid. This
 * path intentionally does NOT run the MiBcs2Decoder: the raw 13-byte-hex scale
 * path remains the sole authoritative decoder. Body composition is derived from
 * the user's profile via the shared RecalculateBodyComposition action, exactly
 * as for a manual weight entry.
 */
final class IngestExternalMeasurement
{
    public function __construct(private readonly RecalculateBodyComposition $recalculate) {}

    public function execute(
        User $user,
        string $externalUuid,
        string $measuredAt,
        int $weightG,
        ?int $impedanceOhm,
        ScaleSourceEnum $source,
    ): ScaleReading {
        $existing = $this->findByExternalUuid($user, $externalUuid);

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user, $externalUuid, $measuredAt, $weightG, $impedanceOhm, $source): ScaleReading {
                $reading = ScaleReading::query()->create([
                    'user_id' => $user->id,
                    'external_uuid' => $externalUuid,
                    'source' => $source->value,
                    'measured_at' => CarbonImmutable::parse($measuredAt),
                    'weight_g' => $weightG,
                    'impedance_ohm' => $impedanceOhm,
                    'stabilized' => true,
                ]);

                $this->recalculate->forReading($reading, $user->profile);

                $fresh = $reading->fresh('bodyComposition');
                $fresh->wasRecentlyCreated = true;

                return $fresh;
            });
        } catch (QueryException $exception) {
            // A concurrent replay of the same external_uuid lost the race: return
            // the winner's row (idempotent).
            $existing = $this->findByExternalUuid($user, $externalUuid);

            if ($existing !== null) {
                return $existing;
            }

            // Otherwise the insert collided with an existing reading of a different
            // provenance on the (user_id, measured_at, weight_g) unique key. Surface
            // a deterministic conflict instead of an opaque 500.
            throw new ConflictHttpException(
                'A reading already exists for this timestamp and weight under a different source.',
                $exception,
            );
        }
    }

    private function findByExternalUuid(User $user, string $externalUuid): ?ScaleReading
    {
        return ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('external_uuid', $externalUuid)
            ->with('bodyComposition')
            ->first();
    }
}
