<?php

declare(strict_types=1);

namespace App\Actions\Scale;

use App\Enums\ScaleSourceEnum;
use App\Models\ScaleReading;
use App\Models\User;
use App\Services\Bluetooth\MiBcs2Decoder;
use App\Services\Bluetooth\MiBcs2Measurement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent ingestion pipeline used by both the Web Bluetooth Livewire
 * component and the Python sidecar's API endpoint. Decoding always happens
 * server-side so the server is the authoritative source of truth.
 */
final class IngestScaleReading
{
    public function __construct(
        private readonly MiBcs2Decoder $decoder,
        private readonly RecalculateBodyComposition $recalculate,
    ) {}

    /**
     * @param  array{
     *     raw_hex?: string|null,
     *     weight_g?: int|null,
     *     impedance_ohm?: int|null,
     *     stabilized?: bool|null,
     *     measured_at?: string|\DateTimeInterface|null,
     *     device_address?: string|null,
     * }  $payload
     *
     * Returns null when a decoded Mi BCS2 frame is an intermediate streaming
     * reading rather than a final weigh-in — the scale notifies continuously as
     * the load settles, and persisting those frames floods the timeline with
     * inconsistent values.
     */
    public function execute(User $user, array $payload, ScaleSourceEnum $source): ?ScaleReading
    {
        $measurement = $this->resolveMeasurement($payload);

        if ($measurement !== null && ! $this->isFinalMeasurement($measurement)) {
            return null;
        }

        $measuredAt = isset($payload['measured_at'])
            ? CarbonImmutable::parse($payload['measured_at'])
            : $measurement?->measuredAt ?? CarbonImmutable::now();

        $weightG = $measurement?->weightGrams ?? (int) ($payload['weight_g'] ?? 0);
        $impedanceOhm = $payload['impedance_ohm'] ?? $measurement?->impedanceOhm;
        $stabilized = $payload['stabilized'] ?? $measurement?->stabilized ?? true;
        $rawPayload = $this->rawPayload($payload, $measurement);

        return DB::transaction(function () use ($user, $source, $measuredAt, $weightG, $impedanceOhm, $stabilized, $payload, $rawPayload) {
            $reading = ScaleReading::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'measured_at' => $measuredAt,
                    'weight_g' => $weightG,
                ],
                [
                    'impedance_ohm' => $impedanceOhm,
                    'stabilized' => $stabilized,
                    'source' => $source->value,
                    'device_address' => $payload['device_address'] ?? null,
                    'raw_payload' => $rawPayload,
                ],
            );

            $wasRecentlyCreated = $reading->wasRecentlyCreated;

            $this->recalculate->forReading($reading, $user->profile);

            $fresh = $reading->fresh('bodyComposition');
            $fresh->wasRecentlyCreated = $wasRecentlyCreated;

            return $fresh;
        });
    }

    /**
     * Only a stabilized, non-zero frame is a real weigh-in. A non-stabilized
     * frame is the live settling stream; a zero weight is the step-off (weight
     * removed) frame. Impedance is deliberately NOT required: the first stable
     * weight-only frame must create the row, and the follow-up impedance frame
     * (same weight, also stabilized) then updates it.
     */
    private function isFinalMeasurement(MiBcs2Measurement $measurement): bool
    {
        return $measurement->stabilized && $measurement->weightGrams > 0;
    }

    private function resolveMeasurement(array $payload): ?MiBcs2Measurement
    {
        if (! isset($payload['raw_hex']) || ! is_string($payload['raw_hex']) || $payload['raw_hex'] === '') {
            return null;
        }

        return $this->decoder->decode($payload['raw_hex']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rawPayload(array $payload, ?MiBcs2Measurement $measurement): array
    {
        $base = [];

        if (isset($payload['raw_hex'])) {
            $base['raw_hex'] = $payload['raw_hex'];
        }

        if ($measurement !== null) {
            $base['decoded'] = $measurement->toArray();
        }

        return $base;
    }
}
