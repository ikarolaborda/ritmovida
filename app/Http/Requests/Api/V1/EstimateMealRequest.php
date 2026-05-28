<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class EstimateMealRequest extends FormRequest
{
    public const string DESCRIPTION = 'description';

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
            self::DESCRIPTION => ['required', 'string', 'max:2000'],
        ];
    }
}
