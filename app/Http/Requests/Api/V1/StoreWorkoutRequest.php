<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\WorkoutSourceEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkoutRequest extends FormRequest
{
    public const string STARTED_AT = 'started_at';

    public const string PERCEIVED_EXERTION = 'perceived_exertion';

    public const string NOTES = 'notes';

    public const string SETS = 'sets';

    public const string CLIENT_GENERATED_UUID = 'client_generated_uuid';

    public const string SOURCE = 'source';

    public const string ACTIVE_ENERGY_KCAL = 'active_energy_kcal';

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
            self::CLIENT_GENERATED_UUID => ['nullable', 'uuid'],
            self::SOURCE => ['nullable', Rule::enum(WorkoutSourceEnum::class)],
            self::STARTED_AT => ['nullable', 'date'],
            self::PERCEIVED_EXERTION => ['nullable', 'integer', 'between:1,10'],
            // Externally measured energy is only accepted for HealthKit imports; a
            // manual client cannot inject calories and bypass the MET calculation.
            self::ACTIVE_ENERGY_KCAL => ['nullable', 'integer', 'between:0,20000', 'prohibited_unless:'.self::SOURCE.','.WorkoutSourceEnum::HealthKit->value],
            self::NOTES => ['nullable', 'string', 'max:1000'],
            self::SETS => ['required', 'array', 'min:1'],
            'sets.*.exercise_id' => ['required', 'integer', 'exists:exercises,id'],
            'sets.*.minutes' => ['nullable', 'numeric', 'between:0,600'],
            'sets.*.reps' => ['nullable', 'integer', 'between:0,1000'],
            'sets.*.weight_kg' => ['nullable', 'numeric', 'between:0,1000'],
        ];
    }
}
