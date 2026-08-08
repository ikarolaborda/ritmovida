<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TherapyBookingStatusEnum;
use Database\Factories\TherapyGuardianConsentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'guardian_name',
    'guardian_contact',
    'notice_version',
    'consented_at',
    'revoked_at',
])]
/**
 * A guardian's permission for a 16 or 17 year old to attend sessions.
 *
 * REVOCATION INVARIANT, decided deliberately rather than by accident:
 * revoking blocks every FUTURE booking immediately, and leaves sessions
 * already booked standing. It does not silently cancel them. A session
 * disappearing from a young person's calendar without a word is its own
 * harm, and a guardian withdrawing permission is a conversation for the
 * practitioner to have, not something the database should decide at
 * midnight. Sessions already booked under a revoked consent are therefore
 * a REVIEW queue, and that queue does not exist yet: see
 * bookingsUnderRevokedConsent().
 *
 * A consent that a booking points at cannot be deleted (restrictOnDelete on
 * therapy_bookings.therapy_guardian_consent_id). Revoking is a state change
 * that preserves the record; deleting would destroy the evidence of what was
 * agreed.
 */
class TherapyGuardianConsent extends Model
{
    /** @use HasFactory<TherapyGuardianConsentFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'consented_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TherapyBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(TherapyBooking::class, 'therapy_guardian_consent_id');
    }

    /**
     * Confirmed, still-upcoming sessions booked under consents that have since
     * been revoked. Nothing consumes this yet; it is the query the practitioner
     * review surface needs, written here so the invariant above is inspectable
     * rather than only described.
     *
     * @return Builder<TherapyBooking>
     */
    public static function bookingsUnderRevokedConsent(): Builder
    {
        return TherapyBooking::query()
            ->where('status', TherapyBookingStatusEnum::Confirmed)
            ->whereHas('guardianConsent', fn (Builder $query) => $query->whereNotNull('revoked_at'))
            ->whereHas('slot', fn (Builder $query) => $query->where('starts_at', '>', now()));
    }
}
