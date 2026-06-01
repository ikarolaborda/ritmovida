<?php

declare(strict_types=1);

namespace App\Services\Prescriptions;

/**
 * One medication line decoded from an SPMS PEM `LRC` record. Carries only the
 * deterministic, non-identifying fields the QR exposes — never the patient.
 *
 * The QR does NOT contain the human-readable drug name (only the Infarmed
 * `product_code`), so `medication_name` is intentionally absent here and is
 * filled by the user in the review step (or, later, an Infarmed resolver).
 */
final readonly class ParsedReceitaLine
{
    public function __construct(
        public int $lineNumber,
        public string $productCode,
        public string $quantity,
        public ?string $validityDate,
        public string $posologyText,
        public string $lineCode,
    ) {}

    /**
     * Shape the line into the existing prescription review-item format so the
     * unchanged confirm() flow can consume it. The five legacy keys keep the
     * contract; the deterministic extras ride along additively.
     *
     * @return array{name: string, dci: string, dose: string, form: string, posology: string, product_code: string, quantity: string, validity_date: string|null, medication_name_source: string}
     */
    public function toReviewItem(): array
    {
        return [
            'name' => '',
            'dci' => '',
            'dose' => '',
            'form' => '',
            'posology' => $this->posologyText,
            'product_code' => $this->productCode,
            'quantity' => $this->quantity,
            'validity_date' => $this->validityDate,
            'medication_name_source' => 'qr_product_code',
        ];
    }

    /**
     * Stable identity for de-duplicating the same line decoded from multiple
     * pages of one receita. Falls back to the product code when the line code
     * is missing or repeats across sections.
     */
    public function dedupeKey(?string $effectiveRxNumber): string
    {
        return implode('|', [
            $effectiveRxNumber ?? '',
            $this->lineNumber,
            $this->lineCode !== '' ? $this->lineCode : $this->productCode,
        ]);
    }
}
