<?php

declare(strict_types=1);

namespace App\Actions\Workouts;

use App\Services\Health\ExerciseCatalogResolver;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\NumberSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;

/**
 * Ask the coach model to propose a training session from a free-text focus
 * (e.g. "30 min full-body for fat loss"). Each suggested exercise is mapped
 * onto the catalog through a deterministic resolver — the AI name is a hint,
 * never an identifier. Unresolved suggestions come back with a null
 * exercise_id so the UI can ask the user to pick. Nothing is persisted here.
 */
final class SuggestWorkout
{
    public function __construct(private readonly ExerciseCatalogResolver $resolver) {}

    /**
     * @return list<array{exercise_id: int|null, name: string, category: string|null, minutes: float, reps: int|null, rationale: string}>
     */
    public function execute(string $focus): array
    {
        $provider = (string) config('heartbeat.coach.provider', 'openai');
        $model = (string) config('heartbeat.coach.model', 'gpt-5-mini');

        $response = Prism::structured()
            ->using($provider, $model)
            ->withSchema($this->schema())
            ->withPrompt(
                'Propose a realistic gym training session for this goal. For each exercise give a common gym name, '
                .'its category (cardio, strength, mobility, or sport), the active minutes to spend on it, a sensible '
                .'rep count for strength moves (0 if not applicable), and a one-line rationale. Prefer widely known '
                .'exercises. Keep it to 4-8 exercises. Goal: '
                .$focus,
            )
            ->asStructured();

        /** @var list<array<string, mixed>> $items */
        $items = $response->structured['items'] ?? [];

        $rows = [];

        foreach ($items as $item) {
            $name = trim((string) ($item['exercise_name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $exercise = $this->resolver->resolve($name);
            $reps = (int) round((float) ($item['reps'] ?? 0));

            $rows[] = [
                'exercise_id' => $exercise?->id,
                'name' => $exercise?->name ?? $name,
                'category' => $exercise?->category?->value ?? (trim((string) ($item['category'] ?? '')) ?: null),
                'minutes' => round((float) ($item['duration_min'] ?? 0), 1),
                'reps' => $reps > 0 ? $reps : null,
                'rationale' => trim((string) ($item['rationale'] ?? '')),
            ];
        }

        return $rows;
    }

    public function schema(): ObjectSchema
    {
        return new ObjectSchema(
            name: 'workout',
            description: 'A suggested training session.',
            properties: [
                new ArraySchema(
                    name: 'items',
                    description: 'Each exercise in the session.',
                    items: new ObjectSchema(
                        name: 'item',
                        description: 'A single suggested exercise.',
                        properties: [
                            new StringSchema('exercise_name', 'Common gym name for the exercise.'),
                            new StringSchema('category', 'cardio, strength, mobility, or sport.'),
                            new NumberSchema('duration_min', 'Active minutes to spend on it.'),
                            new NumberSchema('reps', 'Reps per set for strength moves, else 0.'),
                            new StringSchema('rationale', 'One line on why it fits the goal.'),
                        ],
                        requiredFields: ['exercise_name', 'category', 'duration_min', 'reps', 'rationale'],
                    ),
                ),
            ],
            requiredFields: ['items'],
        );
    }
}
