<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PrescriptionParseSourceEnum;
use App\Enums\PrescriptionStatusEnum;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
}
