<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Models\Exercise;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Maps a free-text exercise name (e.g. from an AI suggestion) onto a catalog
 * Exercise, deterministically. AI output is never trusted as an identifier:
 * an unresolved name returns null so the UI can ask the user to pick, rather
 * than silently logging the wrong exercise.
 */
final class ExerciseCatalogResolver
{
    /**
     * Common AI/user phrasings mapped to a canonical catalog name (normalized).
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'pull up' => 'pull-ups',
        'pullup' => 'pull-ups',
        'pullups' => 'pull-ups',
        'chin up' => 'pull-ups',
        'push up' => 'push-ups',
        'pushup' => 'push-ups',
        'pushups' => 'push-ups',
        'treadmill' => 'running (6 mph)',
        'treadmill run' => 'running (6 mph)',
        'jog' => 'running (6 mph)',
        'jogging' => 'running (6 mph)',
        'run' => 'running (6 mph)',
        'stationary bike' => 'cycling (stationary, moderate)',
        'exercise bike' => 'cycling (stationary, moderate)',
        'spinning' => 'cycling (stationary, moderate)',
        'barbell bench press' => 'bench press',
        'flat bench press' => 'bench press',
        'squat' => 'back squat',
        'barbell squat' => 'back squat',
        'ohp' => 'overhead press',
        'shoulder press' => 'overhead press',
        'military press' => 'overhead press',
        'skipping' => 'jump rope',
        'elliptical trainer' => 'elliptical',
    ];

    private ?Collection $catalog = null;

    /**
     * @return Collection<int, Exercise>
     */
    private function catalog(): Collection
    {
        if ($this->catalog === null) {
            $this->catalog = Exercise::query()->orderBy('name')->get();
        }

        return $this->catalog;
    }

    public function resolve(string $name): ?Exercise
    {
        $needle = $this->normalize($name);

        if ($needle === '') {
            return null;
        }

        if (isset(self::ALIASES[$needle])) {
            $needle = $this->normalize(self::ALIASES[$needle]);
        }

        $byName = $this->catalog()->keyBy(fn (Exercise $e): string => $this->normalize($e->name));

        if ($byName->has($needle)) {
            return $byName->get($needle);
        }

        // Unique substring match (either direction) avoids guessing between
        // rivals: only resolve when exactly one catalog entry is compatible.
        $candidates = $this->catalog()->filter(function (Exercise $e) use ($needle): bool {
            $candidate = $this->normalize($e->name);

            return str_contains($candidate, $needle) || str_contains($needle, $candidate);
        });

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function normalize(string $value): string
    {
        $value = Str::ascii($value);
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }
}
