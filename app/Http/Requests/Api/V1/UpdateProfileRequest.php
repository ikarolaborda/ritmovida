<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\ActivityLevelEnum;
use App\Enums\DiabetesTypeEnum;
use App\Enums\SexEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public const string SEX = 'sex';

    public const string DOB = 'dob';

    public const string HEIGHT_CM = 'height_cm';

    public const string ACTIVITY_LEVEL = 'activity_level';

    public const string IS_DIABETIC = 'is_diabetic';

    public const string DIABETES_TYPE = 'diabetes_type';

    public const string TARGET_WEIGHT_G = 'target_weight_g';

    public const string TARGET_CALORIES_KCAL = 'target_calories_kcal';

    public const string LOCALE = 'locale';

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
            self::SEX => ['nullable', Rule::enum(SexEnum::class)],
            self::DOB => ['nullable', 'date', 'before:today'],
            self::HEIGHT_CM => ['nullable', 'numeric', 'between:50,260'],
            self::ACTIVITY_LEVEL => ['nullable', Rule::enum(ActivityLevelEnum::class)],
            self::IS_DIABETIC => ['sometimes', 'boolean'],
            self::DIABETES_TYPE => [
                Rule::requiredIf(fn (): bool => $this->boolean(self::IS_DIABETIC)),
                'nullable',
                Rule::enum(DiabetesTypeEnum::class),
                Rule::prohibitedIf(fn (): bool => $this->has(self::IS_DIABETIC) && ! $this->boolean(self::IS_DIABETIC)),
            ],
            self::TARGET_WEIGHT_G => ['nullable', 'integer', 'between:20000,400000'],
            self::TARGET_CALORIES_KCAL => ['nullable', 'integer', 'between:800,8000'],
            self::LOCALE => ['sometimes', 'nullable', Rule::in(array_keys(config('heartbeat.locales')))],
        ];
    }
}
