<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A day's gross active-energy total from an external store (Apple Health "Move").
 * Keyed on a user-local calendar DATE (not a timestamp) so the daily aggregate can
 * never be split or duplicated across a timezone boundary.
 */
class StoreDailyActivityRequest extends FormRequest
{
    public const string LOGGED_ON = 'logged_on';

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
            self::LOGGED_ON => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            self::ACTIVE_ENERGY_KCAL => [
                'required',
                'integer',
                'between:0,20000',
            ],
        ];
    }
}
