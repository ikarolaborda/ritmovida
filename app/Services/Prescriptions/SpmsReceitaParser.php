<?php

declare(strict_types=1);

namespace App\Services\Prescriptions;

/**
 * Decodes the QR payloads printed on a Portuguese SNS "Guia de Tratamento"
 * (SPMS PEM "Receita Sem Papel", pipe format v1.3) into medication lines.
 *
 * Each QR payload is base64( gzip( pipe-delimited text ) ). One QR is printed
 * per medication line; a multi-page receita repeats the header and spreads its
 * lines across pages, so identical lines are de-duplicated.
 *
 * This is the authoritative server-side decoder — clients only capture and POST
 * the raw QR strings, exactly as the Bluetooth scale path POSTs raw frames.
 *
 * PHI rule: the `CRC` header also encodes the patient name and número de utente
 * (field index 5). This parser reads ONLY the receita number from `CRC` (index
 * 1) and never the patient fields, so patient identity cannot leak downstream.
 * Warnings are bounded codes — never raw payload fragments.
 */
final class SpmsReceitaParser
{
    private const RECORD_VERSION = 'VER';

    private const RECORD_HEADER = 'CRC';

    private const RECORD_LINE = 'LRC';

    /**
     * @param  list<string>  $qrPayloads  raw QR strings as scanned (base64 of gzipped text)
     */
    public function parse(array $qrPayloads, ?string $rxNumber = null): ParsedReceita
    {
        $version = null;
        $decodedRxNumber = null;
        $warnings = [];

        /** @var list<ParsedReceitaLine> $rawLines */
        $rawLines = [];

        foreach ($qrPayloads as $payload) {
            $text = $this->decode((string) $payload, $warnings);

            if ($text === null) {
                continue;
            }

            foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $record) {
                $fields = explode('|', $record);
                $type = $fields[0] ?? '';

                if ($type === self::RECORD_VERSION) {
                    $version ??= $this->trimmedOrNull($fields[1] ?? null);

                    continue;
                }

                if ($type === self::RECORD_HEADER) {
                    /* Index 1 only — index 5 (patient name + nº utente) is PHI and never read. */
                    $decodedRxNumber ??= $this->trimmedOrNull($fields[1] ?? null);

                    continue;
                }

                if ($type === self::RECORD_LINE) {
                    $line = $this->parseLineRecord($fields);

                    if ($line !== null) {
                        $rawLines[] = $line;
                    }
                }
            }
        }

        $effectiveRxNumber = $decodedRxNumber ?? $this->trimmedOrNull($rxNumber);

        return new ParsedReceita(
            version: $version,
            rxNumber: $effectiveRxNumber,
            lines: $this->deduplicate($rawLines, $effectiveRxNumber),
            warnings: array_values(array_unique($warnings)),
        );
    }

    /**
     * @param  list<string>  $warnings
     */
    private function decode(string $payload, array &$warnings): ?string
    {
        $raw = base64_decode(trim($payload), true);

        if ($raw === false || $raw === '') {
            $warnings[] = 'invalid_base64';

            return null;
        }

        $text = $this->gunzip($raw);

        if ($text === null) {
            $warnings[] = 'invalid_gzip';

            return null;
        }

        return $text;
    }

    private function gunzip(string $raw): ?string
    {
        foreach (['gzdecode', 'gzinflate', 'gzuncompress'] as $decoder) {
            $decoded = @$decoder($raw);

            if ($decoded !== false) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $fields
     */
    private function parseLineRecord(array $fields): ?ParsedReceitaLine
    {
        $productCode = $this->extractProductCode($fields[6] ?? '');
        $posology = trim($fields[7] ?? '');

        /* A line with neither a product code nor posology is noise — skip it. */
        if ($productCode === '' && $posology === '') {
            return null;
        }

        return new ParsedReceitaLine(
            lineNumber: (int) trim($fields[1] ?? ''),
            productCode: $productCode,
            quantity: trim($fields[5] ?? ''),
            validityDate: $this->trimmedOrNull($fields[4] ?? null),
            posologyText: $posology,
            lineCode: trim($fields[2] ?? ''),
        );
    }

    /**
     * The product code is encoded as `^^<code>` (a caret-separated field whose
     * leading manufacturer segment is empty). Take the trailing segment.
     */
    private function extractProductCode(string $field): string
    {
        $parts = explode('^^', $field);

        return trim((string) end($parts));
    }

    /**
     * @param  list<ParsedReceitaLine>  $lines
     * @return list<ParsedReceitaLine>
     */
    private function deduplicate(array $lines, ?string $effectiveRxNumber): array
    {
        $seen = [];
        $unique = [];

        foreach ($lines as $line) {
            $key = $line->dedupeKey($effectiveRxNumber);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $unique[] = $line;
        }

        return $unique;
    }

    private function trimmedOrNull(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
