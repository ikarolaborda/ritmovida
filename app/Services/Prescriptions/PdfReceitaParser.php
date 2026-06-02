<?php

declare(strict_types=1);

namespace App\Services\Prescriptions;

use Illuminate\Support\Facades\Process;

/**
 * Deterministically reads a Portuguese SNS "Guia de Tratamento" PDF by shelling
 * out to poppler's `pdftotext` (no AI, no API key). The PDF's value over the QR
 * codes is the human-readable drug name + dosage + form, which the QR omits.
 *
 * Used deterministic-first by the upload endpoint: when this yields at least one
 * line the AI parser is skipped; otherwise the upload falls back to AI. Because
 * AI is the safety net, this best-effort parser can only save AI calls — it can
 * never make an upload worse — so it stays conservative (confidence-gated).
 *
 * PHI: only medication rows are emitted; the patient/prescriber header lines
 * never match the medication anchor. stdout/stderr are never logged. The caller
 * keeps the uploaded file ephemeral.
 */
class PdfReceitaParser
{
    /**
     * The medication header: `<DCI/name>, <dosage>, <form>, <package> - N unidade(s)`.
     */
    private const HEADER_PATTERN = '/^(.+?),\s*(.+?),\s*([^,]+?),\s*(.+?)\s+-\s+\d+\s+unidade\(s\)/u';

    /**
     * Dosing vocabulary that distinguishes a posology line from cost/legal noise.
     */
    private const POSOLOGY_KEYWORDS = [
        'diário', 'diária', 'comprimido', 'cápsula', 'capsula', 'ampola',
        'toma', 'aplicar', 'unidade', 'vez', 'gota', 'inalaçã', 'saqueta',
        'scoop', 'jejum', 'ao deitar', 'ao acordar',
    ];

    private const EXTRACT_TIMEOUT_SECONDS = 10;

    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $absolutePath): array
    {
        $text = $this->extract($absolutePath);

        if ($text === null) {
            return [];
        }

        return $this->parseText($text);
    }

    /**
     * Run `pdftotext -raw` over the file. Any failure mode — missing binary,
     * non-zero exit, unreadable file, empty output — yields null so the caller
     * falls back to AI rather than failing the request. Output is never logged.
     */
    public function extract(string $absolutePath): ?string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        try {
            $result = Process::timeout(self::EXTRACT_TIMEOUT_SECONDS)
                ->run(['pdftotext', '-raw', '-nopgbrk', $absolutePath, '-']);
        } catch (\Throwable) {
            return null;
        }

        if (! $result->successful()) {
            return null;
        }

        $output = trim($result->output());

        return $output === '' ? null : $output;
    }

    /**
     * Parse the raw `pdftotext -raw` text into review items. Pure and testable
     * with synthetic fixtures — never touches the filesystem or a real binary.
     *
     * @return list<array<string, mixed>>
     */
    public function parseText(string $rawText): array
    {
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', $rawText) ?: []);
        $headerIndexes = $this->headerLineIndexes($lines);

        $items = [];

        foreach ($headerIndexes as $position => $headerIndex) {
            $windowEnd = $headerIndexes[$position + 1] ?? count($lines);
            $window = array_slice($lines, $headerIndex + 1, $windowEnd - $headerIndex - 1);

            preg_match(self::HEADER_PATTERN, $lines[$headerIndex], $header);

            $posology = $this->firstPosology($window);
            $quantity = $this->firstQuantity($window);

            /* Confidence gate: a name plus at least one corroborating field. */
            if ($posology === null && $quantity === null) {
                continue;
            }

            $items[] = [
                'name' => trim($header[1]),
                'dci' => '',
                'dose' => trim($header[2]),
                'form' => trim($header[3]),
                'posology' => $posology ?? '',
                'quantity' => $quantity ?? '',
                'validity_date' => $this->firstValidity($window),
                'medication_name_source' => 'pdf_text',
            ];
        }

        return $items;
    }

    /**
     * @param  list<string>  $lines
     * @return list<int>
     */
    private function headerLineIndexes(array $lines): array
    {
        $indexes = [];

        foreach ($lines as $index => $line) {
            if (preg_match(self::HEADER_PATTERN, $line) === 1) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    /**
     * @param  list<string>  $window
     */
    private function firstPosology(array $window): ?string
    {
        foreach ($window as $line) {
            if ($line === '') {
                continue;
            }

            foreach (self::POSOLOGY_KEYWORDS as $keyword) {
                if (mb_stripos($line, $keyword) !== false) {
                    return $line;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $window
     */
    private function firstQuantity(array $window): ?string
    {
        foreach ($window as $line) {
            if (preg_match('/^\d+$/', $line) === 1) {
                return $line;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $window
     */
    private function firstValidity(array $window): ?string
    {
        foreach ($window as $line) {
            if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $line, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }
}
