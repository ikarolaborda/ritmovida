<?php

declare(strict_types=1);

namespace App\Agents\HealthCoach\Tools;

use App\Agents\HealthCoach\Tools\Concerns\GuardsToolFailures;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Tool as BaseTool;

/**
 * Search the live web through the Tavily Search API.
 *
 * The model invokes this tool whenever it needs information beyond the user's
 * data — e.g. current dietary guidelines, product comparisons, race events.
 */
final class SearchWebTool
{
    use GuardsToolFailures;

    public function __invoke(): BaseTool
    {
        return Tool::as('search_web')
            ->for('Search the live web for nutrition, training, or health information. Returns up to N results with title, url, snippet, and relevance score. Use this whenever the user asks about current research, recommendations, or topics outside their personal data.')
            ->withStringParameter('query', 'The natural-language search query. Be specific.')
            ->withNumberParameter('max_results', 'Maximum number of results to return (1–8).', required: false)
            ->using(fn (string $query, ?int $max_results = null): string => $this->guard('search_web', function () use ($query, $max_results): string {
                $config = config('heartbeat.search.tavily');

                if (empty($config['key'])) {
                    return json_encode([
                        'error' => 'Tavily API key not configured. Tell the user web search is unavailable right now.',
                    ], JSON_THROW_ON_ERROR);
                }

                $response = Http::asJson()
                    ->withToken($config['key'])
                    ->timeout(20)
                    ->post(rtrim($config['endpoint'], '/').'/search', [
                        'query' => $query,
                        'search_depth' => $config['default_depth'],
                        'max_results' => max(1, min(8, $max_results ?? $config['default_max_results'])),
                        'include_answer' => true,
                    ]);

                if (! $response->successful()) {
                    return json_encode([
                        'error' => 'Tavily error: '.$response->status(),
                        'body' => $response->body(),
                    ], JSON_THROW_ON_ERROR);
                }

                $payload = $response->json();

                return json_encode([
                    'answer' => $payload['answer'] ?? null,
                    'results' => collect($payload['results'] ?? [])
                        ->map(fn (array $r): array => [
                            'title' => $r['title'] ?? null,
                            'url' => $r['url'] ?? null,
                            'snippet' => $r['content'] ?? null,
                            'score' => $r['score'] ?? null,
                            'published_date' => $r['published_date'] ?? null,
                        ])
                        ->values()
                        ->all(),
                ], JSON_THROW_ON_ERROR);
            }));
    }
}
