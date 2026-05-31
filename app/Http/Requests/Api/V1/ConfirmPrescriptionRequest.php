<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmPrescriptionRequest extends FormRequest
{
    public const ITEMS = 'items';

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
            self::ITEMS => [
                'required',
                'array',
                'min:1',
            ],
            self::ITEMS.'.*.name' => [
                'required',
                'string',
                'max:255',
            ],
            self::ITEMS.'.*.dci' => [
                'nullable',
                'string',
                'max:255',
            ],
            self::ITEMS.'.*.dose' => [
                'nullable',
                'string',
                'max:255',
            ],
            self::ITEMS.'.*.form' => [
                'nullable',
                'string',
                'max:255',
            ],
            self::ITEMS.'.*.posology' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }
}
