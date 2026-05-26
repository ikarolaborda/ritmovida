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
final class ParsePrescriptionMedications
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
            ->withPrompt(
                'This is a medical prescription (possibly a Portuguese SNS "Guia de Tratamento"). '
                .'Extract every prescribed medication exactly as printed. Use an empty string for any field '
                .'you cannot read. Do not invent medications.',
                [$media],
            )
            ->asStructured();

        /** @var list<array<string, string>> $medications */
        $medications = $response->structured['medications'] ?? [];

        return array_values(array_filter(
            $medications,
            static fn (array $m): bool => trim((string) ($m['name'] ?? '')) !== '',
        ));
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
                            new StringSchema('name', 'Product or brand name as printed.'),
                            new StringSchema('dci', 'Active substance / DCI; empty string if unknown.'),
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
