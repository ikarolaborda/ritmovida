<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\VitalKindEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVitalReadingRequest extends FormRequest
{
    public const string EXTERNAL_UUID = 'external_uuid';

    public const string MEASURED_AT = 'measured_at';

    public const string KIND = 'kind';

    public const string PRIMARY_VALUE = 'primary_value';

    public const string SECONDARY_VALUE = 'secondary_value';

    public const string SOURCE = 'source';

    public const string RAW = 'raw';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::EXTERNAL_UUID => ['required', 'string', 'max:191'],
            self::MEASURED_AT => ['required', 'date'],
            self::KIND => ['required', Rule::enum(VitalKindEnum::class)],
            // Bounds cover both heart rate (bpm) and systolic (mmHg) plausibly;
            // physiologically-impossible values are rejected rather than stored.
            self::PRIMARY_VALUE => ['required', 'integer', 'between:20,300'],
            // Diastolic is mandatory for blood pressure and forbidden otherwise.
            self::SECONDARY_VALUE => ['nullable', 'integer', 'between:20,200', 'required_if:'.self::KIND.','.VitalKindEnum::BloodPressure->value],
            self::SOURCE => ['nullable', Rule::in(['healthkit', 'manual'])],
            self::RAW => ['nullable', 'array'],
        ];
    }
}
