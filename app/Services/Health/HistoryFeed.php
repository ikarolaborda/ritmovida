<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Models\DailyLog;
use App\Models\Meal;
use App\Models\ScaleReading;
use App\Models\User;
use App\Models\Workout;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Builds a unified, chronological activity timeline by merging the user's
 * scale readings, meals, workouts, and daily logs. Derived read-only from the
 * existing tables — there is no history table. Each source is fetched within
 * the window with a per-source cap, then merge-sorted newest-first in PHP.
 */
final class HistoryFeed
{
    private const PER_SOURCE_CAP = 100;

    /**
     * @return list<array{occurred_at: string, sort_key: int, kind: string, icon: string, title: string, summary: string}>
     */
    public function forUser(User $user, ?CarbonInterface $since, int $limit = 200): array
    {
        $items = [
            ...$this->measurements($user, $since),
            ...$this->meals($user, $since),
            ...$this->workouts($user, $since),
            ...$this->dailyLogs($user, $since),
        ];

        // Newest first, with a stable secondary key so equal timestamps don't flicker.
        usort($items, static fn (array $a, array $b): int => [$b['sort_key'], $b['kind']] <=> [$a['sort_key'], $a['kind']]);

        return array_slice($items, 0, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function measurements(User $user, ?CarbonInterface $since): array
    {
        return ScaleReading::query()
            ->where('user_id', $user->id)
            ->where('weight_g', '>', 0)
            ->when($since !== null, fn ($q) => $q->where('measured_at', '>=', $since))
            ->with('bodyComposition')
            ->orderByDesc('measured_at')
            ->limit(self::PER_SOURCE_CAP)
            ->get()
            ->map(function (ScaleReading $r): array {
                $fat = $r->bodyComposition?->body_fat_pct;
                $summary = MetricFormatter::number($r->weightInKg()).' kg'.($fat !== null ? ' · '.MetricFormatter::number($fat).'% '.__('Body fat') : '');

                return $this->item($r->measured_at, 'measurement', 'scale', __('Measurement'), $summary);
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function meals(User $user, ?CarbonInterface $since): array
    {
        return Meal::query()
            ->where('user_id', $user->id)
            ->when($since !== null, fn ($q) => $q->where('logged_at', '>=', $since))
            ->with('items.food')
            ->orderByDesc('logged_at')
            ->limit(self::PER_SOURCE_CAP)
            ->get()
            ->map(function (Meal $m): array {
                $foods = $m->items->map(fn ($i) => $i->food?->name)->filter()->implode(', ');
                $summary = MetricFormatter::number($m->totalCalories()).' kcal'.($foods !== '' ? ' · '.$foods : '');

                return $this->item($m->logged_at, 'meal', 'cake', __(ucfirst($m->type->value)), $summary);
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function workouts(User $user, ?CarbonInterface $since): array
    {
        return Workout::query()
            ->where('user_id', $user->id)
            ->when($since !== null, fn ($q) => $q->where('started_at', '>=', $since))
            ->with('sets.exercise')
            ->orderByDesc('started_at')
            ->limit(self::PER_SOURCE_CAP)
            ->get()
            ->map(function (Workout $w): array {
                $names = $w->sets->map(fn ($s) => $s->exercise?->name)->filter()->map(fn (string $name): string => __($name))->implode(', ');
                $summary = MetricFormatter::number((int) $w->calories_kcal).' kcal'.($names !== '' ? ' · '.$names : '');

                return $this->item($w->started_at, 'workout', 'bolt', __('Workout'), $summary);
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dailyLogs(User $user, ?CarbonInterface $since): array
    {
        return DailyLog::query()
            ->where('user_id', $user->id)
            ->when($since !== null, fn ($q) => $q->where('logged_on', '>=', $since->toDateString()))
            ->orderByDesc('logged_on')
            ->limit(self::PER_SOURCE_CAP)
            ->get()
            ->map(function (DailyLog $d): array {
                $parts = [];
                if ($d->steps !== null) {
                    $parts[] = MetricFormatter::number($d->steps).' '.__('Steps');
                }
                if ($d->water_ml !== null) {
                    $parts[] = MetricFormatter::number($d->water_ml).' ml';
                }
                if ($d->sleep_minutes !== null) {
                    $parts[] = MetricFormatter::number(round($d->sleep_minutes / 60, 1)).' h '.__('Sleep');
                }

                return $this->item($d->logged_on->startOfDay(), 'daily_log', 'document-text', __('Daily log'), implode(' · ', $parts) ?: '—');
            })
            ->all();
    }

    /**
     * @return array{occurred_at: string, sort_key: int, kind: string, icon: string, title: string, summary: string}
     */
    private function item(CarbonInterface $at, string $kind, string $icon, string $title, string $summary): array
    {
        $at = CarbonImmutable::parse($at);

        return [
            'occurred_at' => $at->toIso8601String(),
            'sort_key' => $at->getTimestamp(),
            'kind' => $kind,
            'icon' => $icon,
            'title' => $title,
            'summary' => $summary,
        ];
    }
}
