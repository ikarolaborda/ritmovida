<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Estimate a meal's food items and per-100g nutrition from a free-text
 * description via a Prism structured request. The result is presented for the
 * user to review and edit before anything is saved — never trusted directly.
 */
final class EstimateMealFromText
{
    /**
     * @return list<array{name: string, grams: float, kcal_per_100g: int, protein_g_per_100g: float, carbs_g_per_100g: float, fat_g_per_100g: float, fiber_g_per_100g: float}>
     */
    public function execute(string $description): array
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-5-mini');

        $response = Prism::structured()
            ->using($provider, $model)
            ->withSchema($this->schema())
            ->withPrompt(
                'Break the following meal description into individual food items. For each, estimate the portion '
                .'actually eaten in grams and realistic per-100g nutrition (kcal, protein, carbs, fat, fiber). '
                .'Use 0 for values you cannot estimate. Do not invent foods that were not mentioned. Meal: '
                .$description,
            )
            ->asStructured();

        /** @var list<array<string, mixed>> $items */
        $items = $response->structured['items'] ?? [];

        return array_values(array_map(
            static fn (array $i): array => [
                'name' => trim((string) ($i['name'] ?? '')),
                'grams' => round((float) ($i['grams'] ?? 0), 2),
                'kcal_per_100g' => (int) round((float) ($i['kcal_per_100g'] ?? 0)),
                'protein_g_per_100g' => round((float) ($i['protein_g_per_100g'] ?? 0), 2),
                'carbs_g_per_100g' => round((float) ($i['carbs_g_per_100g'] ?? 0), 2),
                'fat_g_per_100g' => round((float) ($i['fat_g_per_100g'] ?? 0), 2),
                'fiber_g_per_100g' => round((float) ($i['fiber_g_per_100g'] ?? 0), 2),
            ],
            array_filter($items, static fn (array $i): bool => trim((string) ($i['name'] ?? '')) !== ''),
        ));
    }

    public function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'meal',
            description: 'Foods estimated from a meal description.',
            properties: [
                new ArraySchema(
                    name: 'items',
                    description: 'Each food in the meal.',
                    items: new ObjectSchema(
                        name: 'item',
                        description: 'A single food and its portion.',
                        properties: [
                            new StringSchema('name', 'Food name.'),
                            new NumberSchema('grams', 'Portion eaten, in grams.'),
                            new NumberSchema('kcal_per_100g', 'Energy per 100 g, in kcal.'),
                            new NumberSchema('protein_g_per_100g', 'Protein grams per 100 g.'),
                            new NumberSchema('carbs_g_per_100g', 'Carbohydrate grams per 100 g.'),
                            new NumberSchema('fat_g_per_100g', 'Fat grams per 100 g.'),
                            new NumberSchema('fiber_g_per_100g', 'Fiber grams per 100 g.'),
                        ],
                        requiredFields: ['name', 'grams', 'kcal_per_100g', 'protein_g_per_100g', 'carbs_g_per_100g', 'fat_g_per_100g', 'fiber_g_per_100g'],
                    ),
                ),
            ],
            requiredFields: ['items'],
        );
    }
}
