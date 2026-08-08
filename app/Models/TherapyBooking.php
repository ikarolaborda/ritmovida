<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TherapyBookingStatusEnum;
use App\Enums\TherapyReasonCodeEnum;
use Database\Factories\TherapyBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'therapy_slot_id',
    'therapy_guardian_consent_id',
    'status',
    'reason_code',
    'client_timezone',
    'notice_version',
    'consented_at',
    'booked_at',
    'cancelled_at',
    'client_generated_uuid',
])]
class TherapyBooking extends Model
{
    /** @use HasFactory<TherapyBookingFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => TherapyBookingStatusEnum::class,
            'reason_code' => TherapyReasonCodeEnum::class,
            'consented_at' => 'immutable_datetime',
            'booked_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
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
     * The guardian permission this booking was made under, when the client was
     * a minor. Null for an adult booking.
     *
     * @return BelongsTo<TherapyGuardianConsent, $this>
     */
    public function guardianConsent(): BelongsTo
    {
        return $this->belongsTo(TherapyGuardianConsent::class, 'therapy_guardian_consent_id');
    }

    /**
     * @return BelongsTo<TherapySlot, $this>
     */
    public function slot(): BelongsTo
    {
        return $this->belongsTo(TherapySlot::class, 'therapy_slot_id');
    }
}
