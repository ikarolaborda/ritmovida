<?php

declare(strict_types=1);

namespace App\Services\Therapy;

/**
 * Why a user may or may not book, as a value the UI and the API can both
 * render without re-deriving the rules.
 */
enum TherapyEligibility: string
{
    case Eligible = 'eligible';
    case DateOfBirthMissing = 'date_of_birth_missing';
    case UnderMinimumAge = 'under_minimum_age';
    case GuardianConsentRequired = 'guardian_consent_required';

    public function label(): string
    {
        return match ($this) {
            self::Eligible => __('You can book a session'),
            self::DateOfBirthMissing => __('Add your date of birth in your profile before booking a session'),
            self::UnderMinimumAge => __('Sessions are available from 16 years old'),
            self::GuardianConsentRequired => __('A parent or guardian needs to give consent before your first session'),
        };
    }

    public function allowsBooking(): bool
    {
        return $this === self::Eligible;
    }
}
