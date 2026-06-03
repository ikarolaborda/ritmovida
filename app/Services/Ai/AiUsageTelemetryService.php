<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiFeatureEnum;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Observe-only read model over {@see AiUsage} that sizes the AI-spend tail per user and segment
 * before enforcement is flipped on. It segments each consuming user as free / paid_under_cap /
 * paid_over_cap against the SAME pool limits and entitlement spine the quota gate uses, so the
 * cohort it reports cannot drift from what enforcement would actually see.
 *
 * Cost is an ESTIMATE: the usage event table holds one row per call with no token counts and the
 * coach streams, so real provider spend is not captured. Per-call cost constants live in
 * `heartbeat.subscriptions.telemetry.cost_per_call` and are meant to be revised from the first paid
 * cohort's actuals. Real token capture is deliberately deferred — it needs a migration plus token
 * plumbing through the streaming call sites, a separate slice. Nothing here feeds gating.
 */
final class AiUsageTelemetryService
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * Per-user usage rows for one calendar-month period (defaults to the current month, app tz),
     * ordered by estimated cost descending so the spend tail is at the top. Only users with at
     * least one metered call in the period appear — an entitled but idle user costs nothing.
     *
     * @return list<array{user_id: int, email: string, entitled: bool, segment: string, estimations_used: int, coach_messages_used: int, estimated_cost_usd: float}>
     */
    public function report(?string $period = null): array
    {
        $period ??= $this->currentPeriod();

        $perUserPool = $this->aggregateByUserAndPool($period);

        if ($perUserPool === []) {
            return [];
        }

        // Full rows, not a column subset: the entitlement sources read user state (e.g. comp's
        // subscription_comped_at), so a narrowed select would silently make every user look free.
        $users = User::query()
            ->whereIn('id', array_keys($perUserPool))
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($perUserPool as $userId => $poolCounts) {
            $user = $users->get($userId);

            if ($user === null) {
                // Defensive only: the usage FK cascades on user delete, so an orphan row cannot
                // normally exist — skip rather than invent a row if one ever does.
                continue;
            }

            // One entitlement resolution per consuming user. For free users this fans out to the
            // billing sources (Apple/Paddle), so it is an N+1 by user — acceptable for an occasional
            // observe-only ops report, not a hot path; revisit if the cohort grows large.
            $entitled = $this->entitlements->hasActiveEntitlement($user);

            $rows[] = [
                'user_id' => (int) $userId,
                'email' => (string) $user->email,
                'entitled' => $entitled,
                'segment' => $this->segment($entitled, $poolCounts),
                'estimations_used' => $poolCounts['estimations'] ?? 0,
                'coach_messages_used' => $poolCounts['coach_messages'] ?? 0,
                'estimated_cost_usd' => $this->estimatedCost($poolCounts),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['estimated_cost_usd'] <=> $a['estimated_cost_usd']);

        return $rows;
    }

    /**
     * Cohort totals for the period: active users, a count per segment, how many paid users are over
     * the fair-use cap, and the total estimated monthly AI cost.
     *
     * @return array{period: string, active_users: int, segments: array{free: int, paid_under_cap: int, paid_over_cap: int}, over_cap_users: int, estimated_cost_usd: float}
     */
    public function summary(?string $period = null): array
    {
        $period ??= $this->currentPeriod();
        $rows = $this->report($period);

        $segments = ['free' => 0, 'paid_under_cap' => 0, 'paid_over_cap' => 0];
        $totalCost = 0.0;

        foreach ($rows as $row) {
            $segments[$row['segment']]++;
            $totalCost += $row['estimated_cost_usd'];
        }

        return [
            'period' => $period,
            'active_users' => count($rows),
            'segments' => $segments,
            'over_cap_users' => $segments['paid_over_cap'],
            'estimated_cost_usd' => round($totalCost, 2),
        ];
    }

    /**
     * One grouped query, bounded to a single period, pivoted in PHP into per-user pool counts.
     *
     * @return array<int, array<string, int>> user id => [pool => count]
     */
    private function aggregateByUserAndPool(string $period): array
    {
        $grouped = DB::table((new AiUsage)->getTable())
            ->where('usage_period', $period)
            ->select('user_id', 'feature', DB::raw('count(*) as usage_count'))
            ->groupBy('user_id', 'feature')
            ->get();

        $perUserPool = [];

        foreach ($grouped as $row) {
            $pool = AiFeatureEnum::from((string) $row->feature)->pool();
            $userId = (int) $row->user_id;

            $perUserPool[$userId][$pool] = ($perUserPool[$userId][$pool] ?? 0) + (int) $row->usage_count;
        }

        return $perUserPool;
    }

    /**
     * A user is over the cap the moment any pool reaches its paid limit — the same boundary the gate
     * blocks at (allowed only while used < limit). Limits resolve through the enum, so this tracks
     * whatever the paid config says without re-declaring it.
     *
     * @param  array<string, int>  $poolCounts
     */
    private function segment(bool $entitled, array $poolCounts): string
    {
        if (! $entitled) {
            return 'free';
        }

        foreach (AiFeatureEnum::cases() as $feature) {
            $used = $poolCounts[$feature->pool()] ?? 0;

            if ($used >= $feature->paidLimit()) {
                return 'paid_over_cap';
            }
        }

        return 'paid_under_cap';
    }

    /**
     * @param  array<string, int>  $poolCounts
     */
    private function estimatedCost(array $poolCounts): float
    {
        $cost = 0.0;

        foreach ($poolCounts as $pool => $count) {
            $cost += $count * (float) config('heartbeat.subscriptions.telemetry.cost_per_call.'.$pool, 0.0);
        }

        return round($cost, 4);
    }

    private function currentPeriod(): string
    {
        $timezone = (string) config('heartbeat.timezone', config('app.timezone', 'UTC'));

        return CarbonImmutable::now($timezone)->format('Y-m');
    }
}
