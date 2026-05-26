<?php

declare(strict_types=1);

namespace App\Actions\Scale;

use App\Models\BodyComposition;
use App\Models\Profile;
use App\Models\ScaleReading;
use App\Models\User;
use App\Services\Health\BodyCompositionCalculator;

/**
 * Derives and persists body-composition metrics for scale readings.
 *
 * The estimate depends on profile anchor data (height, age, sex) that a user
 * commonly fills in *after* their first weigh-in. This action is therefore the
 * single place that writes a `BodyComposition`, reused both at ingestion time
 * and whenever the profile changes, so previously blank readings are backfilled.
 */
final class RecalculateBodyComposition
{
    public function __construct(
        private readonly BodyCompositionCalculator $calculator,
    ) {}

    public function forReading(ScaleReading $reading, ?Profile $profile): BodyComposition
    {
        $estimate = $this->calculator->estimate($reading->weight_g, $reading->impedance_ohm, $profile);

        return BodyComposition::query()->updateOrCreate(
            ['scale_reading_id' => $reading->id],
            array_merge(['user_id' => $reading->user_id], $estimate),
        );
    }

    /**
     * Recompute every reading the user owns against their current profile.
     *
     * @return int Number of readings recomputed.
     */
    public function forUser(User $user): int
    {
        $profile = $user->profile;
        $count = 0;

        $user->scaleReadings()->each(function (ScaleReading $reading) use ($profile, &$count): void {
            $this->forReading($reading, $profile);
            $count++;
        });

        return $count;
    }
}
