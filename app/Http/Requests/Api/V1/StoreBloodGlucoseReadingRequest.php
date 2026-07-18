<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use App\Enums\GlucoseUnitEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBloodGlucoseReadingRequest extends FormRequest
{
    public const string MEASURED_AT = 'measured_at';

    public const string PERIOD = 'period';

    public const string MEASUREMENT_CONTEXT = 'measurement_context';

    public const string VALUE = 'value';

    public const string UNIT = 'unit';

    public const string NOTES = 'notes';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::MEASURED_AT => ['required', 'date'],
            self::PERIOD => ['required', Rule::enum(GlucosePeriodEnum::class)],
            self::MEASUREMENT_CONTEXT => ['sometimes', Rule::enum(GlucoseMeasurementContextEnum::class)],
            self::VALUE => [
                'required',
                'numeric',
                Rule::when(
                    $this->input(self::UNIT) === GlucoseUnitEnum::MillimolesPerLiter->value,
                    ['between:1.1,55.5'],
                    ['between:20,1000'],
                ),
            ],
            self::UNIT => ['sometimes', Rule::enum(GlucoseUnitEnum::class)],
            self::NOTES => ['nullable', 'string', 'max:500'],
        ];
    }
}
