<?php

declare(strict_types=1);

namespace App\Actions\Therapy;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapyReasonCodeEnum;
use App\Enums\TherapySlotStatusEnum;
use App\Exceptions\TherapyNotEligibleException;
use App\Exceptions\TherapySlotUnavailableException;
use App\Models\TherapyBooking;
use App\Models\TherapySlot;
use App\Models\User;
use App\Services\Therapy\TherapyEligibilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Claims a slot for a client.
 *
 * The correctness mechanism is the affected-row count of a conditional
 * UPDATE, not the row lock. lockForUpdate() is a no-op on SQLite, so a test
 * suite running on SQLite can never prove a lock works; the row count is
 * true on both engines and is testable. The lock stays because it serialises
 * the contending transactions on Postgres and turns a lost race into a short
 * wait instead of a retry.
 */
final class BookTherapySlot
{
    public function __construct(private readonly TherapyEligibilityService $eligibility) {}

    public function execute(
        User $user,
        int $slotId,
        TherapyReasonCodeEnum $reasonCode,
        string $clientTimezone,
        ?string $clientGeneratedUuid = null,
        ?CarbonImmutable $now = null,
    ): TherapyBooking {
        $now ??= CarbonImmutable::now();

        $eligibility = $this->eligibility->for($user, $now);

        if (! $eligibility->allowsBooking()) {
            throw new TherapyNotEligibleException($eligibility);
        }

        /*
         * Pinned here, not inside the transaction, so the booking records the
         * exact consent the eligibility decision was made on. Revoking it later
         * is a state change on that row; the booking keeps pointing at it.
         */
        $guardianConsent = $this->eligibility->activeGuardianConsentFor($user);

        return DB::transaction(function () use ($user, $slotId, $reasonCode, $clientTimezone, $clientGeneratedUuid, $guardianConsent, $now): TherapyBooking {
            $existing = $this->existingBooking($user, $clientGeneratedUuid);

            if ($existing !== null) {
                return $existing;
            }

            $slot = TherapySlot::query()->whereKey($slotId)->lockForUpdate()->first();

            if ($slot === null) {
                throw new TherapySlotUnavailableException;
            }

            $leadMinutes = (int) config('heartbeat.therapy.booking_lead_minutes', 120);

            if ($slot->starts_at->lessThan($now->addMinutes($leadMinutes))) {
                throw new TherapySlotUnavailableException;
            }

            $claimed = TherapySlot::query()
                ->whereKey($slotId)
                ->where('status', TherapySlotStatusEnum::Open->value)
                ->update(['status' => TherapySlotStatusEnum::Booked->value]);

            if ($claimed !== 1) {
                throw new TherapySlotUnavailableException;
            }

            return TherapyBooking::query()->create([
                'user_id' => $user->id,
                'therapy_slot_id' => $slot->id,
                'therapy_guardian_consent_id' => $guardianConsent?->id,
                'status' => TherapyBookingStatusEnum::Confirmed,
                'reason_code' => $reasonCode,
                'client_timezone' => $clientTimezone,
                'notice_version' => (string) config('heartbeat.therapy.notice_version', '1'),
                'consented_at' => $now,
                'booked_at' => $now,
                'client_generated_uuid' => $clientGeneratedUuid,
            ]);
        });
    }

    /*
     * The mobile client retries; the same uuid must return the same booking
     * rather than consume a second slot. This mirrors the client_generated_uuid
     * idempotency the scale and vitals ingest paths already use.
     */
    private function existingBooking(User $user, ?string $clientGeneratedUuid): ?TherapyBooking
    {
        if ($clientGeneratedUuid === null) {
            return null;
        }

        return TherapyBooking::query()
            ->where('user_id', $user->id)
            ->where('client_generated_uuid', $clientGeneratedUuid)
            ->first();
    }
}
