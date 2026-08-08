<?php

declare(strict_types=1);

namespace App\Services\Therapy;

use App\Models\TherapyGuardianConsent;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The age gate for therapy booking.
 *
 * Booking opens at 16. 16 and 17 year olds are still minors in Brazil and
 * across most of the EU, so they additionally need a recorded guardian
 * consent that has not been revoked.
 *
 * profiles.dob is nullable, and an unknown age is NOT treated as an adult:
 * a missing date of birth fails closed. Getting that backwards would let
 * anyone book by leaving a field empty, which is the whole gate defeated by
 * inaction.
 */
final class TherapyEligibilityService
{
    public function for(User $user, ?CarbonImmutable $now = null): TherapyEligibility
    {
        $now ??= CarbonImmutable::now();

        $dob = $user->profile?->dob;

        if ($dob === null) {
            return TherapyEligibility::DateOfBirthMissing;
        }

        $age = CarbonImmutable::parse($dob)->diffInYears($now, absolute: false);

        $minimumAge = (int) config('heartbeat.therapy.minimum_age', 16);
        $guardianConsentBelowAge = (int) config('heartbeat.therapy.guardian_consent_below_age', 18);

        if ($age < $minimumAge) {
            return TherapyEligibility::UnderMinimumAge;
        }

        if ($age >= $guardianConsentBelowAge) {
            return TherapyEligibility::Eligible;
        }

        if ($this->activeGuardianConsentFor($user) === null) {
            return TherapyEligibility::GuardianConsentRequired;
        }

        return TherapyEligibility::Eligible;
    }

    /**
     * The consent a minor's booking is made under, so the booking can point at
     * the exact permission rather than at the fact that one existed once.
     */
    public function activeGuardianConsentFor(User $user): ?TherapyGuardianConsent
    {
        return TherapyGuardianConsent::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('consented_at')
            ->first();
    }
}
