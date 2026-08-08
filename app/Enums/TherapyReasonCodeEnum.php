<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A bounded reason for the appointment, deliberately not free text.
 *
 * Anything typed by the client would be a health disclosure sitting in a
 * database with no encryption at rest, no export path and no deletion path.
 * A three-value code carries enough for the practitioner to prepare and
 * nothing that reads as a clinical record.
 */
enum TherapyReasonCodeEnum: string
{
    case FirstSession = 'first_session';
    case FollowUp = 'follow_up';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FirstSession => __('First session'),
            self::FollowUp => __('Follow-up session'),
            self::Other => __('Something else'),
        };
    }
}
