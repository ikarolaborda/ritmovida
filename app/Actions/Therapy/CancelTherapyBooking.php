<?php

declare(strict_types=1);

namespace App\Actions\Therapy;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapySlotStatusEnum;
use App\Models\TherapyBooking;
use App\Models\TherapySlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Releases a booking and returns its slot to the open pool.
 *
 * Cancelling an already-cancelled booking is a no-op rather than an error:
 * a double tap on a phone must not resurrect and re-release a slot.
 */
final class CancelTherapyBooking
{
    public function execute(
        TherapyBooking $booking,
        TherapyBookingStatusEnum $cancelledStatus = TherapyBookingStatusEnum::CancelledByClient,
        ?CarbonImmutable $now = null,
    ): TherapyBooking {
        $now ??= CarbonImmutable::now();

        if ($booking->status->isCancelled()) {
            return $booking;
        }

        return DB::transaction(function () use ($booking, $cancelledStatus, $now): TherapyBooking {
            $released = TherapyBooking::query()
                ->whereKey($booking->id)
                ->where('status', TherapyBookingStatusEnum::Confirmed->value)
                ->update([
                    'status' => $cancelledStatus->value,
                    'cancelled_at' => $now,
                ]);

            if ($released !== 1) {
                return $booking->refresh();
            }

            /*
             * Only a Booked slot goes back into the pool. If the practitioner
             * has since Blocked the time, a client cancellation must not
             * quietly make it bookable again.
             */
            TherapySlot::query()
                ->whereKey($booking->therapy_slot_id)
                ->where('status', TherapySlotStatusEnum::Booked->value)
                ->update(['status' => TherapySlotStatusEnum::Open->value]);

            return $booking->refresh();
        });
    }
}
