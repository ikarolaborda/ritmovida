<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ScanPrescriptionRequest extends FormRequest
{
    public const QR_PAYLOADS = 'qr_payloads';

    public const RX_NUMBER = 'rx_number';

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
            self::QR_PAYLOADS => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],
            self::QR_PAYLOADS.'.*' => [
                'required',
                'string',
                'max:8192',
            ],
            self::RX_NUMBER => [
                'nullable',
                'string',
                'max:32',
            ],
        ];
    }

    /**
     * Bounded messages that never echo the submitted payload values, so a
     * malformed scan cannot reflect PHI-bearing content back into a response.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            self::QR_PAYLOADS.'.required' => __('At least one scanned code is required.'),
            self::QR_PAYLOADS.'.*.string' => __('Each scanned code must be text.'),
            self::QR_PAYLOADS.'.*.max' => __('A scanned code is too long.'),
        ];
    }
}
