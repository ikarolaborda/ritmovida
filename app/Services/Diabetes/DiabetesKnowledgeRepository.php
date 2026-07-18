<?php

declare(strict_types=1);

namespace App\Services\Diabetes;

use App\Enums\DiabetesTypeEnum;
use Illuminate\Support\Str;

final class DiabetesKnowledgeRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, ?DiabetesTypeEnum $diabetesType = null, int $limit = 5): array
    {
        $queryTokens = $this->tokens($query);
        $type = $diabetesType?->value;

        $ranked = collect($this->entries())
            ->filter(fn (array $entry): bool => $type === null
                || in_array('all', $entry['types'], true)
                || in_array($type, $entry['types'], true))
            ->map(function (array $entry) use ($query, $queryTokens, $type): array {
                $entry['relevance_score'] = $this->score($entry, $query, $queryTokens, $type);

                return $entry;
            })
            ->sortByDesc('relevance_score')
            ->take(max(1, min(8, $limit)))
            ->values();

        return $ranked->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function entries(): array
    {
        /** @var array<int, array<string, mixed>> $entries */
        $entries = require resource_path('knowledge/diabetes.php');

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<int, string>  $queryTokens
     */
    private function score(array $entry, string $query, array $queryTokens, ?string $type): int
    {
        $normalizedQuery = $this->normalize($query);
        $title = $this->normalize((string) $entry['title']);
        $topics = $this->normalize(implode(' ', $entry['topics']));
        $keywords = $this->normalize(implode(' ', $entry['keywords']));
        $summary = $this->normalize((string) $entry['summary']);

        $score = $normalizedQuery !== '' && str_contains($title, $normalizedQuery) ? 12 : 0;

        foreach ($queryTokens as $token) {
            $score += str_contains($title, $token) ? 5 : 0;
            $score += str_contains($topics, $token) ? 4 : 0;
            $score += str_contains($keywords, $token) ? 3 : 0;
            $score += str_contains($summary, $token) ? 1 : 0;
        }

        if ($type !== null && in_array($type, $entry['types'], true)) {
            $score += 4;
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $value): array
    {
        $stopWords = ['a', 'an', 'and', 'as', 'at', 'com', 'da', 'de', 'diabetes', 'do', 'e', 'for', 'in', 'is', 'of', 'o', 'or', 'para', 'the', 'to', 'with'];
        $tokens = preg_split('/[^a-z0-9]+/', $this->normalize($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $tokens,
            fn (string $token): bool => strlen($token) > 1 && ! in_array($token, $stopWords, true),
        )));
    }

    private function normalize(string $value): string
    {
        return strtolower(Str::ascii($value));
    }
}
