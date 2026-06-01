<?php

declare(strict_types=1);

namespace App\Services\Prescriptions;

/**
 * The deterministic result of decoding one SNS receita's QR payloads.
 *
 * Deliberately PHI-minimal: it carries the prescription's medication lines and,
 * transiently, the receita number used to reconcile multi-page scans — but
 * never the patient name or número de utente that the `CRC` record also holds.
 */
final readonly class ParsedReceita
{
    /**
     * @param  list<ParsedReceitaLine>  $lines
     * @param  list<string>  $warnings  bounded codes only — never raw payload fragments
     */
    public function __construct(
        public ?string $version,
        public ?string $rxNumber,
        public array $lines,
        public array $warnings,
    ) {}

    public function hasLines(): bool
    {
        return $this->lines !== [];
    }

    /**
     * Map the lines into the existing parsed_json review shape.
     *
     * @return list<array<string, mixed>>
     */
    public function toReviewItems(): array
    {
        return array_map(
            static fn (ParsedReceitaLine $line): array => $line->toReviewItem(),
            $this->lines,
        );
    }
}
