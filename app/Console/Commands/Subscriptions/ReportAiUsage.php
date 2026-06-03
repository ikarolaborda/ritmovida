<?php

declare(strict_types=1);

namespace App\Console\Commands\Subscriptions;

use App\Services\Ai\AiUsageTelemetryService;
use Illuminate\Console\Command;

/**
 * Observe-only AI cost telemetry for one calendar month: per-user usage segmented as
 * free / paid_under_cap / paid_over_cap with an estimated AI cost, plus cohort totals. Read-only —
 * it never touches entitlement or the meter. Costs are estimates (see {@see AiUsageTelemetryService}),
 * sized for reviewing the fair-use cap and pricing before enforcement, not for accounting.
 */
class ReportAiUsage extends Command
{
    /**
     * @var string
     */
    protected $signature = 'subscriptions:usage-report {--period= : Calendar month YYYY-MM (defaults to the current month)} {--json : Emit machine-readable JSON instead of a table}';

    /**
     * @var string
     */
    protected $description = 'Report estimated AI cost telemetry per user and segment for a month (observe-only).';

    public function handle(AiUsageTelemetryService $telemetry): int
    {
        $period = $this->option('period') ?: null;

        if ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period) !== 1) {
            $this->error('--period must be in YYYY-MM format.');

            return self::INVALID;
        }

        $summary = $telemetry->summary($period);
        $rows = $telemetry->report($period);

        if ($this->option('json')) {
            $this->line((string) json_encode(['summary' => $summary, 'rows' => $rows], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->renderTable($summary, $rows);

        return self::SUCCESS;
    }

    /**
     * @param  array{period: string, active_users: int, segments: array{free: int, paid_under_cap: int, paid_over_cap: int}, over_cap_users: int, estimated_cost_usd: float}  $summary
     * @param  list<array{user_id: int, email: string, entitled: bool, segment: string, estimations_used: int, coach_messages_used: int, estimated_cost_usd: float}>  $rows
     */
    private function renderTable(array $summary, array $rows): void
    {
        $this->info("AI usage telemetry — {$summary['period']} (estimated cost, observe-only)");
        $this->line(sprintf(
            'Active users: %d  |  free: %d  paid_under_cap: %d  paid_over_cap: %d  |  est. monthly cost: $%s',
            $summary['active_users'],
            $summary['segments']['free'],
            $summary['segments']['paid_under_cap'],
            $summary['segments']['paid_over_cap'],
            number_format($summary['estimated_cost_usd'], 2),
        ));

        if ($rows === []) {
            $this->line('No metered AI usage in this period.');

            return;
        }

        $this->table(
            ['User', 'Email', 'Segment', 'Estimations', 'Coach msgs', 'Est. cost (USD)'],
            array_map(static fn (array $row): array => [
                $row['user_id'],
                $row['email'],
                $row['segment'],
                $row['estimations_used'],
                $row['coach_messages_used'],
                number_format($row['estimated_cost_usd'], 4),
            ], $rows),
        );
    }
}
