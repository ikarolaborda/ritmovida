<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreWorkoutRequest extends FormRequest
{
    public const string STARTED_AT = 'started_at';

    public const string PERCEIVED_EXERTION = 'perceived_exertion';

    public const string NOTES = 'notes';

    public const string SETS = 'sets';

    public const string CLIENT_GENERATED_UUID = 'client_generated_uuid';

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
            self::STARTED_AT => ['nullable', 'date'],
            self::PERCEIVED_EXERTION => ['nullable', 'integer', 'between:1,10'],
            self::NOTES => ['nullable', 'string', 'max:1000'],
            self::SETS => ['required', 'array', 'min:1'],
            'sets.*.exercise_id' => ['required', 'integer', 'exists:exercises,id'],
            'sets.*.minutes' => ['nullable', 'numeric', 'between:0,600'],
            'sets.*.reps' => ['nullable', 'integer', 'between:0,1000'],
            'sets.*.weight_kg' => ['nullable', 'numeric', 'between:0,1000'],
        ];
    }
}
