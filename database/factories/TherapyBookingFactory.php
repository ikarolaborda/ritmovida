<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapyReasonCodeEnum;
use App\Models\TherapyBooking;
use App\Models\TherapySlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TherapyBooking>
 */
class TherapyBookingFactory extends Factory
{
    protected $model = TherapyBooking::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'therapy_slot_id' => TherapySlot::factory()->booked(),
            'status' => TherapyBookingStatusEnum::Confirmed,
            'reason_code' => TherapyReasonCodeEnum::FirstSession,
            'client_timezone' => 'America/Sao_Paulo',
            'notice_version' => '2026-08-09',
            'consented_at' => CarbonImmutable::now(),
            'booked_at' => CarbonImmutable::now(),
        ];
    }
}
