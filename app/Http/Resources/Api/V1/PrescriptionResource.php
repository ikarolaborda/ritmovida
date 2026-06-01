<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\PrescriptionStatusEnum;
use App\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Prescription
 */
class PrescriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_filename' => $this->original_filename,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'parse_source' => $this->parse_source?->value,
            'mime' => $this->mime,
            'items' => $this->normalizedItems(),
            /*
             * Bounded machine code only — the raw parser exception is kept in the
             * database for server logs but never leaked to the client.
             */
            'error' => $this->errorCode(),
            'message' => $this->message(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizedItems(): array
    {
        $raw = is_array($this->parsed_json) ? $this->parsed_json : [];

        return array_values(array_map(
            static function (array $item): array {
                $normalized = [
                    'name' => (string) ($item['name'] ?? ''),
                    'dci' => (string) ($item['dci'] ?? ''),
                    'dose' => (string) ($item['dose'] ?? ''),
                    'form' => (string) ($item['form'] ?? ''),
                    'posology' => (string) ($item['posology'] ?? ''),
                ];

                /*
                 * Deterministic QR lines ride additive keys the AI path never
                 * sets — exposed only when present so the existing item shape
                 * (and its clients) stay backward compatible.
                 */
                foreach (['product_code', 'quantity', 'medication_name_source'] as $extra) {
                    if (array_key_exists($extra, $item)) {
                        $normalized[$extra] = (string) ($item[$extra] ?? '');
                    }
                }

                if (array_key_exists('validity_date', $item)) {
                    $normalized['validity_date'] = $item['validity_date'] !== null
                        ? (string) $item['validity_date']
                        : null;
                }

                return $normalized;
            },
            array_filter($raw, 'is_array'),
        ));
    }

    private function errorCode(): ?string
    {
        if ($this->status !== PrescriptionStatusEnum::Failed) {
            return null;
        }

        return match ($this->error) {
            'no_api_key' => 'no_api_key',
            'no_lines' => 'no_lines',
            default => 'parse_failed',
        };
    }

    /**
     * Human-facing guidance derived from the terminal status, so the client can
     * fall back to manual entry without inventing its own copy.
     */
    private function message(): ?string
    {
        return match (true) {
            $this->status === PrescriptionStatusEnum::Failed && $this->error === 'no_api_key' => __('AI parsing is unavailable (no API key configured). You can still add medications manually.'),
            $this->status === PrescriptionStatusEnum::Failed && $this->error === 'no_lines' => __('No medications could be read from this scan. Try again or add them manually.'),
            $this->status === PrescriptionStatusEnum::Failed => __('Could not parse this prescription.'),
            $this->status === PrescriptionStatusEnum::Parsed && $this->normalizedItems() === [] => __('No medications could be read from this file. Try a clearer scan or add them manually.'),
            default => null,
        };
    }
}
