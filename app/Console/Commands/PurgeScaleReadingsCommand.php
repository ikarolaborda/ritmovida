<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ScaleSourceEnum;
use App\Models\ScaleReading;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One-off correction tool: remove scale readings that should not have been
 * stored — chiefly the Mi BCS2 streaming/partial frames that flooded the
 * timeline before the ingest gate was added. Dry-run by default; deletes only
 * with --apply, and cascades each reading's body_composition row.
 */
class PurgeScaleReadingsCommand extends Command
{
    protected $signature = 'scale:purge-readings
        {--email= : Resolve the owner by email (mutually exclusive with --user-id)}
        {--user-id= : Resolve the owner by id (mutually exclusive with --email)}
        {--date= : Day to purge, Y-m-d, in the app timezone}
        {--minute= : Optional minute within the day, H:i (e.g. 09:04)}
        {--only-unstable : Restrict to non-stabilized or zero-weight rows}
        {--apply : Actually delete; without it the command only previews}
        {--force : Skip the interactive confirmation when applying}';

    protected $description = 'Preview and delete a user\'s scale readings within a day/minute window (dry-run by default).';

    public function handle(): int
    {
        $user = $this->resolveUser();

        if ($user === null) {
            return self::FAILURE;
        }

        $date = (string) $this->option('date');
        $onlyUnstable = (bool) $this->option('only-unstable');

        // --date may be omitted ONLY for a junk sweep: deleting an entire user's history without a
        // window is never allowed, but sweeping their non-stabilized/zero-weight rows across all
        // dates is the intended one-shot cleanup of the pre-gate streaming flood.
        if ($date === '' && ! $onlyUnstable) {
            $this->error('--date (Y-m-d) is required, unless --only-unstable is set (all-time junk sweep).');

            return self::FAILURE;
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $minute = $this->option('minute') !== null ? (string) $this->option('minute') : null;
        $start = null;
        $end = null;

        if ($date !== '') {
            try {
                /*
                 * createFromFormat fills missing time components from "now", so the
                 * time floor is set explicitly rather than relying on the parse.
                 */
                $start = $minute !== null
                    ? CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$minute, $timezone)->startOfMinute()
                    : CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay();
            } catch (\Throwable) {
                $this->error('Could not parse --date/--minute. Use Y-m-d and H:i.');

                return self::FAILURE;
            }

            $end = $minute !== null ? $start->addMinute() : $start->addDay();
        }

        $rows = $this->matchQuery($user, $start, $end)
            ->orderBy('measured_at')
            ->orderBy('id')
            ->get(['id', 'measured_at', 'weight_g', 'stabilized', 'source']);

        $this->line(sprintf('User: #%d %s <%s>', $user->id, $user->name, $user->email));
        $this->line(sprintf('Timezone: %s', $timezone));

        if ($start === null) {
            $this->warn('Window: ALL DATES — junk sweep (non-stabilized or zero-weight rows across the user\'s full history).');
        } else {
            $this->line(sprintf('Window: [%s, %s)', $start->toIso8601String(), $end->toIso8601String()));
        }

        if ($rows->isEmpty()) {
            $this->info('No matching readings.');

            return self::SUCCESS;
        }

        $this->table(
            ['id', 'measured_at', 'weight_g', 'stabilized', 'source'],
            $rows->map(static fn (ScaleReading $row): array => [
                $row->id,
                $row->measured_at?->toIso8601String(),
                $row->weight_g,
                $row->stabilized ? 'true' : 'false',
                $row->source instanceof ScaleSourceEnum ? $row->source->value : (string) $row->source,
            ])->all(),
        );

        if (! $this->option('apply')) {
            $this->warn(sprintf('DRY RUN: %d reading(s) would be deleted (with their body_composition). Re-run with --apply.', $rows->count()));

            return self::SUCCESS;
        }

        if (! $this->option('force')
            && ! $this->confirm(sprintf('Permanently delete %d reading(s) for %s?', $rows->count(), $user->email))) {
            $this->info('Aborted. Nothing deleted.');

            return self::SUCCESS;
        }

        $ids = $rows->pluck('id')->all();

        $deleted = DB::transaction(static fn (): int => ScaleReading::query()->whereIn('id', $ids)->delete());

        $this->info(sprintf('Deleted %d reading(s); related body_composition rows removed by cascade.', $deleted));

        return self::SUCCESS;
    }

    private function resolveUser(): ?User
    {
        $email = $this->option('email');
        $userId = $this->option('user-id');

        if (($email === null) === ($userId === null)) {
            $this->error('Provide exactly one of --email or --user-id.');

            return null;
        }

        $user = $email !== null
            ? User::query()->where('email', (string) $email)->first()
            : User::query()->find((int) $userId);

        if ($user === null) {
            $this->error('No user found for the given identifier.');
        }

        return $user;
    }

    /**
     * @return Builder<ScaleReading>
     */
    private function matchQuery(User $user, ?CarbonImmutable $start, ?CarbonImmutable $end): Builder
    {
        $query = ScaleReading::query()->where('user_id', $user->id);

        if ($start !== null && $end !== null) {
            $query->where('measured_at', '>=', $start)
                ->where('measured_at', '<', $end);
        }

        if ($this->option('only-unstable')) {
            $query->where(static function (Builder $inner): void {
                $inner->where('stabilized', false)
                    ->orWhereNull('stabilized')
                    ->orWhere('weight_g', '<=', 0);
            });
        }

        return $query;
    }
}
