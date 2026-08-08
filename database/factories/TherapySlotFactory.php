<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TherapySlotStatusEnum;
use App\Models\TherapySlot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapySlot>
 */
class TherapySlotFactory extends Factory
{
    protected $model = TherapySlot::class;

    /*
     * therapy_slots.starts_at is unique, so a random start time collides as
     * soon as a test makes more than a handful of slots. Each slot takes the
     * next hour instead: deterministic, always distinct, and always far
     * enough ahead to clear the booking lead time.
     */
    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = CarbonImmutable::now()->addDays(2)->startOfHour()->addHours(self::$sequence++);

        return [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(50),
            'practitioner_timezone' => 'America/Sao_Paulo',
            'local_date' => $startsAt->toDateString(),
            'status' => TherapySlotStatusEnum::Open,
        ];
    }

    public function booked(): self
    {
        return $this->state(fn (): array => ['status' => TherapySlotStatusEnum::Booked]);
    }

    public function blocked(): self
    {
        return $this->state(fn (): array => ['status' => TherapySlotStatusEnum::Blocked]);
    }
}
