<?php

declare(strict_types=1);

namespace App\Actions\Prescriptions;

use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Prism\ValueObjects\Media\Document;
use Prism\Prism\ValueObjects\Media\Image;

/**
 * Extract a medication list from an uploaded prescription (e.g. a Portuguese
 * SNS "Guia de Tratamento" PDF or a photo) using a Prism structured request.
 *
 * The parse is never trusted directly — the caller presents the result for the
 * user to review and edit before anything is persisted.
 */
class ParsePrescriptionMedications
{
    /**
     * @return list<array{name: string, dci: string, dose: string, form: string, posology: string}>
     */
    public function execute(string $absolutePath, ?string $mime): array
    {
        $provider = (string) config('heartbeat.prescriptions.provider', 'openai');
        $model = (string) config('heartbeat.prescriptions.model', 'gpt-4o-mini');

        $media = $mime !== null && str_starts_with($mime, 'image/')
            ? Image::fromLocalPath($absolutePath)
            : Document::fromLocalPath($absolutePath);

        $response = Prism::structured()
            ->using($provider, $model)
            ->withSchema($this->schema())
            ->withPrompt($this->prompt($this->languageLabel(app()->getLocale())), [$media])
            ->asStructured();

        /** @var list<array<string, string>> $medications */
        $medications = $response->structured['medications'] ?? [];

        return array_values(array_filter(
            $medications,
            static fn (array $m): bool => trim((string) ($m['name'] ?? '')) !== '',
        ));
    }

    /**
     * The human-readable language the AI should write localizable fields in, derived from the app
     * locale. The DCI ("Denominação Comum Internacional") is the localized common substance name, so
     * a pt-BR user expects "Levotiroxina", not "Levothyroxine".
     */
    public function languageLabel(string $locale): string
    {
        return match ($locale) {
            'pt_BR', 'pt-BR', 'pt' => 'Brazilian Portuguese (pt-BR)',
            'en', 'en_US', 'en-US' => 'English',
            default => $locale,
        };
    }

    public function prompt(string $language): string
    {
        return 'This is a medical prescription (possibly a Portuguese SNS "Guia de Tratamento"). '
            .'Extract every prescribed medication and keep each medication name exactly as printed. '
            .'Do not add medications that are not on the document. For every extracted medication, also '
            .'give its active substance (DCI / INN): infer it from the medication or brand name using '
            .'well-established pharmaceutical knowledge even when the document does not print it, and for a '
            .'fixed-dose combination list all active substances separated by commas. Leave a field empty '
            .'only when you cannot read it, and prefer an empty dci over a guess for regional, ambiguous, '
            .'compounded, or partially legible names. Do not invent values. '
            .'Write the active substance (dci), dose, form, and posology in '.$language.'; '
            .'keep the medication name exactly as printed.';
    }

    /**
     * Every property is required (OpenAI strict structured outputs); unknown
     * values come back as empty strings rather than being omitted.
     */
    public function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'prescription',
            description: 'Medications extracted from a medical prescription.',
            properties: [
                new ArraySchema(
                    name: 'medications',
                    description: 'Each prescribed medication on the document.',
                    items: new ObjectSchema(
                        name: 'medication',
                        description: 'A single prescribed item.',
                        properties: [
                            new StringSchema('name', 'Product or brand name exactly as printed.'),
                            new StringSchema('dci', 'Active substance(s) / DCI / INN for this medication, inferred from the name using well-established pharmaceutical knowledge when not printed; comma-separated for fixed-dose combinations; empty string only if it cannot be determined with confidence.'),
                            new StringSchema('dose', 'Strength, e.g. "500 mg"; empty string if unknown.'),
                            new StringSchema('form', 'Form, e.g. tablet, capsule, injection; empty string if unknown.'),
                            new StringSchema('posology', 'How to take it, e.g. "1x/day"; empty string if unknown.'),
                        ],
                        requiredFields: ['name', 'dci', 'dose', 'form', 'posology'],
                    ),
                ),
            ],
            requiredFields: ['medications'],
        );
    }
}
