<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\ScaleSourceEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMeasurementRequest extends FormRequest
{
    public const string EXTERNAL_UUID = 'external_uuid';

    public const string MEASURED_AT = 'measured_at';

    public const string WEIGHT_G = 'weight_g';

    public const string IMPEDANCE_OHM = 'impedance_ohm';

    public const string SOURCE = 'source';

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
            self::EXTERNAL_UUID => ['required', 'uuid'],
            self::MEASURED_AT => ['required', 'date'],
            self::WEIGHT_G => ['required', 'integer', 'between:10000,400000'],
            self::IMPEDANCE_OHM => ['nullable', 'integer', 'between:100,2000'],
            // Only already-derived external sources may use this path; the raw-hex
            // sources go through /scale-readings so the server stays sole decoder.
            self::SOURCE => ['nullable', Rule::in([ScaleSourceEnum::HealthKit->value, ScaleSourceEnum::Manual->value])],
        ];
    }
}
