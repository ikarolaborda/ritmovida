<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Prism\ValueObjects\Media\Image;

/**
 * Read a packaged food's Nutrition Facts panel from a photo and return its
 * per-100g nutrition in the SAME shape as {@see EstimateMealFromText}, so the
 * result drops straight into the existing review-and-edit flow before any save.
 *
 * Why a photo at all: the free-text AI estimate guesses generic foods, which
 * drifts from the exact figures printed on a package. The label is ground truth.
 *
 * Correctness rule: labels are printed per-serving OR per-100g, and Food stores
 * per-100g. The MODEL only transcribes what is printed (basis + serving size +
 * the values as shown); the conversion to per-100g is done HERE, deterministically.
 * An item whose basis cannot be safely converted to grams (unknown basis, or a
 * per-serving panel with no gram serving size) is DROPPED rather than guessed —
 * a multiplicative nutrition error would be worse than the estimate it replaces.
 */
final class EstimateMealFromLabel
{
    /**
     * @return list<array{name: string, grams: float, kcal_per_100g: int, protein_g_per_100g: float, carbs_g_per_100g: float, fat_g_per_100g: float, fiber_g_per_100g: float}>
     */
    public function execute(string $absolutePath, ?string $mime): array
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-5-mini');

        $image = $mime !== null
            ? Image::fromLocalPath($absolutePath, $mime)
            : Image::fromLocalPath($absolutePath);

        $response = Prism::structured()
            ->using($provider, $model)
            ->withSchema($this->schema())
            ->withPrompt($this->prompt(), [$image])
            ->asStructured();

        /** @var list<array<string, mixed>> $items */
        $items = $response->structured['items'] ?? [];

        return array_values(array_filter(array_map(
            fn (array $i): ?array => $this->normalize($i),
            $items,
        )));
    }

    /**
     * Convert one transcribed panel to the per-100g item shape, or null when it
     * cannot be done safely.
     *
     * @param  array<string, mixed>  $raw
     * @return array{name: string, grams: float, kcal_per_100g: int, protein_g_per_100g: float, carbs_g_per_100g: float, fat_g_per_100g: float, fiber_g_per_100g: float}|null
     */
    private function normalize(array $raw): ?array
    {
        $name = trim((string) ($raw['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $basis = (string) ($raw['basis'] ?? 'unknown');
        $servingG = (float) ($raw['serving_size_g'] ?? 0);

        $factor = match ($basis) {
            'per_100g' => 1.0,
            'per_serving' => $servingG > 0 ? 100.0 / $servingG : 0.0,
            default => 0.0,
        };

        if ($factor <= 0) {
            return null;
        }

        $grams = $basis === 'per_serving' && $servingG > 0
            ? round($servingG, 2)
            : ($servingG > 0 ? round($servingG, 2) : 100.0);

        return [
            'name' => $name,
            'grams' => $grams,
            'kcal_per_100g' => (int) round((float) ($raw['kcal'] ?? 0) * $factor),
            'protein_g_per_100g' => round((float) ($raw['protein_g'] ?? 0) * $factor, 2),
            'carbs_g_per_100g' => round((float) ($raw['carbs_g'] ?? 0) * $factor, 2),
            'fat_g_per_100g' => round((float) ($raw['fat_g'] ?? 0) * $factor, 2),
            'fiber_g_per_100g' => round((float) ($raw['fiber_g'] ?? 0) * $factor, 2),
        ];
    }

    public function prompt(): string
    {
        return 'This image is a packaged food\'s Nutrition Facts / nutrition information panel. '
            .'Transcribe EXACTLY what is printed — do not convert, recompute, or invent values. '
            .'For each distinct product panel visible, report: the product name (or a short description '
            .'if no brand name is shown); the basis the values are printed against ("per_100g" when the '
            .'column is per 100 g, "per_serving" when it is per serving/portion, otherwise "unknown"); the '
            .'serving size in grams if a gram weight is printed (0 if it is only in ml, pieces, or not shown); '
            .'and the printed energy (kcal), protein, carbohydrate, fat, and fiber for that same basis. '
            .'Use 0 for any nutrient not printed. If the panel lists values per 100 ml or per piece with no '
            .'gram weight, set basis to "unknown". Only include panels you can actually read.';
    }

    public function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'nutrition_label',
            description: 'Nutrition facts transcribed verbatim from a package photo.',
            properties: [
                new ArraySchema(
                    name: 'items',
                    description: 'Each readable product panel in the photo.',
                    items: new ObjectSchema(
                        name: 'item',
                        description: 'One product panel, values as printed.',
                        properties: [
                            new StringSchema('name', 'Product/brand name as printed, or a short description.'),
                            new StringSchema('basis', 'What the values are printed per: "per_100g", "per_serving", or "unknown".'),
                            new NumberSchema('serving_size_g', 'Serving size in grams if printed, else 0.'),
                            new NumberSchema('kcal', 'Energy in kcal for the stated basis.'),
                            new NumberSchema('protein_g', 'Protein grams for the stated basis.'),
                            new NumberSchema('carbs_g', 'Carbohydrate grams for the stated basis.'),
                            new NumberSchema('fat_g', 'Fat grams for the stated basis.'),
                            new NumberSchema('fiber_g', 'Fiber grams for the stated basis.'),
                        ],
                        requiredFields: ['name', 'basis', 'serving_size_g', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g'],
                    ),
                ),
            ],
            requiredFields: ['items'],
        );
    }
}
