<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use App\Enums\AiRecommendationKindEnum;
use App\Models\AiRecommendation;
use App\Models\User;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Prism\Tool as BaseTool;

final class LogRecommendationTool
{
    use GuardsToolFailures;

    public function __construct(private readonly User $user) {}

    public function __invoke(): BaseTool
    {
        return Tool::as('log_recommendation')
            ->for('Persist a coaching recommendation for the user so they can revisit it later. Call this after every substantive recommendation.')
            ->withStringParameter('title', 'Short headline (≤ 80 chars).')
            ->withStringParameter('body_md', 'Markdown body with the recommendation and rationale.')
            ->withParameter(
                new ArraySchema(
                    name: 'source_urls',
                    description: 'List of source URLs you cited. Empty array if none.',
                    items: new StringSchema('url', 'A fully-qualified URL.'),
                ),
                required: false,
            )
            ->using(fn (string $title, string $body_md, ?array $source_urls = null): string => $this->guard('log_recommendation', function () use ($title, $body_md, $source_urls): string {
                $rec = AiRecommendation::query()->create([
                    'user_id' => $this->user->id,
                    'kind' => AiRecommendationKindEnum::Adhoc->value,
                    'title' => mb_substr($title, 0, 255),
                    'body_md' => $body_md,
                    'generated_at' => now(),
                    'sources' => array_values(array_filter($source_urls ?? [])),
                ]);

                return json_encode([
                    'logged' => true,
                    'recommendation_id' => $rec->id,
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
