<?php

declare(strict_types=1);

namespace App\Services\Coach;

use App\Enums\CoachMemoryKindEnum;
use App\Models\CoachMemory;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The coach's long-term, per-user memory of durable facts (preferences, goals, conditions,
 * constraints). Every read and write is hard-scoped to a single user, so one user's memories can
 * never surface to or collide with another's. Storage is portable (no vector extension) and recall
 * is embedding-free — bounded top-N by salience and recency, which is efficient at personal scale.
 */
final class CoachMemoryService
{
    private const int SALIENCE_MIN = 1;

    private const int SALIENCE_MAX = 5;

    private const int DEFAULT_CAP = 200;

    /**
     * Persist a durable fact, idempotently. Re-remembering the same fact (by normalised content)
     * updates the existing row and bumps salience toward the ceiling rather than duplicating.
     */
    public function remember(
        User $user,
        string $content,
        CoachMemoryKindEnum $kind,
        int $salience = 3,
        string $source = 'coach',
    ): CoachMemory {
        $content = trim($content);
        $salience = $this->clampSalience($salience);

        $memory = CoachMemory::query()->firstOrNew([
            'user_id' => $user->id,
            'content_hash' => $this->hash($content),
        ]);

        $memory->kind = $kind;
        $memory->content = $content;
        $memory->source = $source;
        $memory->is_active = true;
        $memory->salience = $memory->exists
            ? min(self::SALIENCE_MAX, max((int) $memory->salience, $salience))
            : $salience;

        $memory->save();

        $this->pruneToCap($user);

        return $memory;
    }

    /**
     * The bounded, kind-aware set injected into the system prompt. Safety-relevant kinds
     * (conditions, instructions) are always included first so they can't be crowded out by recent
     * trivia; the remaining slots go to the most salient, most recent facts.
     *
     * @return Collection<int, CoachMemory>
     */
    public function recallFor(User $user, int $limit = 20): Collection
    {
        $active = CoachMemory::query()
            ->where('user_id', $user->id)
            ->active()
            ->orderByDesc('salience')
            ->orderByDesc('updated_at')
            ->get();

        $protected = $active->filter(fn (CoachMemory $memory): bool => $memory->kind->isProtected());
        $others = $active->reject(fn (CoachMemory $memory): bool => $memory->kind->isProtected());

        return $protected->concat($others)->take($limit)->values();
    }

    /**
     * Coach-initiated forget: the fact is no longer true. Soft (reversible, keeps the audit row);
     * recall ignores inactive memories. A user-initiated delete hard-removes the row instead.
     */
    public function forgetByContent(User $user, string $content): bool
    {
        $memory = CoachMemory::query()
            ->where('user_id', $user->id)
            ->where('content_hash', $this->hash(trim($content)))
            ->first();

        if ($memory === null) {
            return false;
        }

        $memory->is_active = false;
        $memory->save();

        return true;
    }

    /**
     * Keep storage and recall cost bounded. Protected kinds are never auto-pruned; the lowest-value
     * (least salient, oldest) prunable facts beyond the cap are hard-removed.
     */
    public function pruneToCap(User $user, int $cap = self::DEFAULT_CAP): void
    {
        $activeCount = CoachMemory::query()
            ->where('user_id', $user->id)
            ->active()
            ->count();

        if ($activeCount <= $cap) {
            return;
        }

        $overflow = $activeCount - $cap;

        $prunable = CoachMemory::query()
            ->where('user_id', $user->id)
            ->active()
            ->whereNotIn('kind', $this->protectedKindValues())
            ->orderBy('salience')
            ->orderBy('updated_at')
            ->limit($overflow)
            ->get();

        foreach ($prunable as $memory) {
            $memory->delete();
        }
    }

    private function hash(string $content): string
    {
        $normalised = Str::lower(trim((string) preg_replace('/\s+/', ' ', $content)));

        return hash('sha256', $normalised);
    }

    private function clampSalience(int $salience): int
    {
        return max(self::SALIENCE_MIN, min(self::SALIENCE_MAX, $salience));
    }

    /**
     * @return list<string>
     */
    private function protectedKindValues(): array
    {
        return array_values(array_map(
            fn (CoachMemoryKindEnum $kind): string => $kind->value,
            array_filter(CoachMemoryKindEnum::cases(), fn (CoachMemoryKindEnum $kind): bool => $kind->isProtected()),
        ));
    }
}
