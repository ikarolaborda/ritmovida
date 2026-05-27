<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\MealTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMealRequest extends FormRequest
{
    public const string TYPE = 'type';

    public const string LOGGED_AT = 'logged_at';

    public const string NOTES = 'notes';

    public const string ITEMS = 'items';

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
            self::TYPE => ['required', Rule::enum(MealTypeEnum::class)],
            self::LOGGED_AT => ['nullable', 'date'],
            self::NOTES => ['nullable', 'string', 'max:1000'],
            self::ITEMS => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.grams' => ['required', 'numeric', 'between:0.1,5000'],
            'items.*.kcal_per_100g' => ['required', 'integer', 'between:0,1000'],
            'items.*.protein_g_per_100g' => ['nullable', 'numeric', 'between:0,100'],
            'items.*.carbs_g_per_100g' => ['nullable', 'numeric', 'between:0,100'],
            'items.*.fat_g_per_100g' => ['nullable', 'numeric', 'between:0,100'],
            'items.*.fiber_g_per_100g' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }
}
