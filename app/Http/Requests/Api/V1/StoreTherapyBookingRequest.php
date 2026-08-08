<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\TherapyReasonCodeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreTherapyBookingRequest extends FormRequest
{
    public const THERAPY_SLOT_ID = 'therapy_slot_id';

    public const REASON_CODE = 'reason_code';

    public const CLIENT_TIMEZONE = 'client_timezone';

    public const CLIENT_GENERATED_UUID = 'client_generated_uuid';

    public const CONSENT_ACCEPTED = 'consent_accepted';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            self::THERAPY_SLOT_ID => [
                'required',
                'integer',
                'exists:therapy_slots,id',
            ],
            self::REASON_CODE => [
                'required',
                Rule::enum(TherapyReasonCodeEnum::class),
            ],
            self::CLIENT_TIMEZONE => [
                'required',
                'string',
                'timezone',
            ],
            self::CLIENT_GENERATED_UUID => [
                'nullable',
                'uuid',
            ],
            /*
             * The client must have seen and accepted the notice. Booking a
             * session about compulsions is itself a health disclosure, so
             * agreement is recorded explicitly rather than inferred from the
             * act of booking.
             */
            self::CONSENT_ACCEPTED => [
                'required',
                'accepted',
            ],
        ];
    }
}
