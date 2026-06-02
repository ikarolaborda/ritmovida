<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Counts and records metered AI usage against a calendar-month free-tier quota.
 *
 * Counting keys off the stored {@see AiUsage} `usage_period` (a YYYY-MM bucket computed in the app
 * timezone at insert time), so monthly totals are timezone-correct without comparing stored UTC
 * timestamps against app-tz month boundaries.
 */
final class FeatureUsageService
{
    /**
     * Window within which an identical request fingerprint is treated as the same submission (a
     * double-click / network retry) rather than a fresh use. Keeps the meter accurate without
     * permanently suppressing a legitimate identical prompt later in the month.
     */
    private const RETRY_WINDOW_SECONDS = 60;

    /**
     * How many uses the pool of the given feature has consumed in the current calendar month.
     */
    public function countThisPeriod(User $user, AiFeatureEnum $feature): int
    {
        return AiUsage::query()
            ->where('user_id', $user->id)
            ->whereIn('feature', array_map(static fn (AiFeatureEnum $f): string => $f->value, $feature->poolFeatures()))
            ->where('usage_period', $this->periodKey())
            ->count();
    }

    /**
     * Record one successful AI call. Idempotent on a non-null fingerprint via the unique index, and
     * never throws into the caller: a retry collapses silently and any other persistence failure is
     * logged, so metering can never fail the user's request.
     */
    public function recordUsage(User $user, AiFeatureEnum $feature, ?string $fingerprint = null): void
    {
        try {
            AiUsage::query()->create([
                'user_id' => $user->id,
                'feature' => $feature,
                'usage_period' => $this->periodKey(),
                'used_at' => CarbonImmutable::now(),
                'request_fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Same (user, feature, period, fingerprint) already recorded — a retry or a concurrent
            // duplicate. Idempotent by design; nothing to do.
        } catch (\Throwable $exception) {
            Log::warning('ai_usage.record_failed', [
                'user_id' => $user->id,
                'feature' => $feature->value,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * A retry-scoped fingerprint for input-driven surfaces (meal/workout). Identical input within the
     * same short window dedupes; the same input later in the month falls in a new window and counts
     * again, so legitimate repeats are not undercounted.
     */
    public function retryFingerprint(AiFeatureEnum $feature, User $user, string $input): string
    {
        $bucket = intdiv(CarbonImmutable::now()->getTimestamp(), self::RETRY_WINDOW_SECONDS);

        return hash('sha256', $feature->value.'|'.$user->id.'|'.trim($input).'|'.$bucket);
    }

    /**
     * A turn-scoped fingerprint for the coach: keyed to the user message being answered, so a
     * reconnect/retry of the same turn records once while each new user turn records anew.
     */
    public function turnFingerprint(AiFeatureEnum $feature, int|string $turnId): string
    {
        return $feature->value.'|'.$turnId;
    }

    public function periodStart(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfMonth();
    }

    /**
     * When the current free-tier window resets — the start of next calendar month, app timezone.
     */
    public function resetAt(): CarbonInterface
    {
        return $this->periodStart()->addMonth();
    }

    private function periodKey(): string
    {
        return CarbonImmutable::now($this->timezone())->format('Y-m');
    }

    private function timezone(): string
    {
        return (string) config('heartbeat.timezone', config('app.timezone', 'UTC'));
    }
}
