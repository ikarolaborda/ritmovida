<?php

declare(strict_types=1);

namespace App\Actions\Therapy;

use App\Enums\TherapySlotStatusEnum;
use App\Models\TherapySlot;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Materialises bookable slots from a practitioner-local date range and a list
 * of local start times.
 *
 * The times are authored in the practitioner's own zone and converted to UTC
 * for storage, which is the only order that survives a daylight-saving change:
 * "10:00 every Tuesday" is a local fact, and the UTC instant behind it moves
 * twice a year. local_date is kept alongside so a practitioner-day query never
 * has to do zone arithmetic, the same trick blood_glucose_readings uses.
 */
final class OpenTherapySlots
{
    /**
     * @param  list<string>  $localStartTimes  clock times in the practitioner's zone, e.g. ['09:00', '10:30']
     * @return int how many slots were created; existing ones are left alone
     */
    public function execute(CarbonImmutable $fromLocalDate, CarbonImmutable $toLocalDate, array $localStartTimes): int
    {
        $timezone = (string) config('heartbeat.therapy.timezone', config('heartbeat.timezone', 'UTC'));
        $sessionMinutes = (int) config('heartbeat.therapy.session_minutes', 50);

        $zone = new DateTimeZone($timezone);
        $created = 0;

        for ($day = $fromLocalDate->startOfDay(); $day->lessThanOrEqualTo($toLocalDate); $day = $day->addDay()) {
            foreach ($localStartTimes as $localStartTime) {
                [$hour, $minute] = array_pad(array_map('intval', explode(':', $localStartTime)), 2, 0);

                $localStart = CarbonImmutable::create(
                    $day->year,
                    $day->month,
                    $day->day,
                    $hour,
                    $minute,
                    0,
                    $zone,
                );

                if ($localStart === null) {
                    continue;
                }

                $slot = TherapySlot::query()->firstOrCreate(
                    ['starts_at' => $localStart->utc()],
                    [
                        'ends_at' => $localStart->addMinutes($sessionMinutes)->utc(),
                        'practitioner_timezone' => $timezone,
                        'local_date' => $localStart->toDateString(),
                        'status' => TherapySlotStatusEnum::Open,
                    ],
                );

                if ($slot->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }
}
