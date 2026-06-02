<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PrescriptionParseSourceEnum;
use App\Enums\PrescriptionStatusEnum;
use Carbon\CarbonImmutable;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'original_filename',
    'path',
    'mime',
    'status',
    'parse_source',
    'parsed_json',
    'error',
])]
class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'status' => PrescriptionStatusEnum::class,
            'parse_source' => PrescriptionParseSourceEnum::class,
            'parsed_json' => 'array',
        ];
    }

    /**
     * Whether this prescription has an uploaded source file. QR scans carry no
     * file, so the absence of a path is meaningful rather than an error.
     */
    public function hasStoredFile(): bool
    {
        return filled($this->path);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A same-named file the user already uploaded today that is not yet fully imported. The
     * file-upload paths use this to block a duplicate re-upload (the bug-era cause of stuck rows)
     * while still allowing a fresh import once the prior one is confirmed. Scoped to today's
     * boundaries in the app timezone.
     *
     * @param  Builder<Prescription>  $query
     * @return Builder<Prescription>
     */
    public function scopeUnprocessedDuplicateToday(Builder $query, int $userId, string $filename): Builder
    {
        $start = CarbonImmutable::now($this->appTimezone())->startOfDay();

        return $query->where('user_id', $userId)
            ->where('original_filename', $filename)
            ->where('status', '!=', PrescriptionStatusEnum::Confirmed->value)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $start->addDay());
    }

    private function appTimezone(): string
    {
        return (string) config('heartbeat.timezone', config('app.timezone', 'UTC'));
    }
}
