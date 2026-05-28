<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SuggestWorkoutRequest extends FormRequest
{
    public const string FOCUS = 'focus';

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
            self::FOCUS => ['required', 'string', 'max:500'],
        ];
    }
}
