<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Models\User;
use App\Services\Diabetes\DiabetesKnowledgeRepository;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

final class SearchDiabetesGuidanceTool
{
    use GuardsToolFailures;

    public function __construct(
        private readonly User $user,
        private readonly ?DiabetesKnowledgeRepository $repository = null,
    ) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('search_diabetes_guidance')
            ->for("Retrieve curated, cited diabetes guidance matched to this user's clinician-supplied diabetes type. Use it before tailoring meals, training, or daily movement from glucose data. It does not diagnose, reclassify diabetes, or provide medication/insulin dosing.")
            ->withStringParameter('query', 'The specific guidance topic, such as fasting meal patterns, type 1 exercise safety, post-meal walking, hypoglycemia, or gestational diabetes.')
            ->withNumberParameter('max_results', 'Maximum evidence chunks to return (1–8).', required: false)
            ->using(fn (string $query, ?int $max_results = null): string => $this->guard('search_diabetes_guidance', function () use ($query, $max_results): string {
                $profile = $this->user->profile;
                $repository = $this->repository ?? app(DiabetesKnowledgeRepository::class);

                return json_encode([
                    'corpus_reviewed_at' => '2026-07-18',
                    'diabetes_type' => $profile?->diabetes_type?->value,
                    'diagnostic_boundary' => 'Use only the profile type diagnosed by the care team; never infer a type from journal readings.',
                    'medication_boundary' => 'Do not recommend medication, insulin dose, correction factor, or insulin-to-carbohydrate ratio changes.',
                    'results' => $repository->search(
                        query: $query,
                        diabetesType: $profile?->diabetes_type,
                        limit: max(1, min(8, $max_results ?? 5)),
                    ),
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
