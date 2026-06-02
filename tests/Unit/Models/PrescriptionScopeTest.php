<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\PrescriptionStatusEnum;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PrescriptionScopeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function unprocessed_duplicate_today_matches_only_todays_same_file_unconfirmed_rows(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));

        $user = User::factory()->create();
        $other = User::factory()->create();

        $match = Prescription::factory()->for($user)->create([
            'original_filename' => 'rx.pdf',
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        // Confirmed -> already fully processed, so not a blocking duplicate.
        Prescription::factory()->for($user)->create([
            'original_filename' => 'rx.pdf',
            'status' => PrescriptionStatusEnum::Confirmed->value,
        ]);

        // Different filename, different user -> out of scope.
        Prescription::factory()->for($user)->create([
            'original_filename' => 'other.pdf',
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);
        Prescription::factory()->for($other)->create([
            'original_filename' => 'rx.pdf',
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);

        // Yesterday's same-file unconfirmed upload is outside today's window.
        $yesterday = Prescription::factory()->for($user)->create([
            'original_filename' => 'rx.pdf',
            'status' => PrescriptionStatusEnum::Parsed->value,
        ]);
        $yesterday->forceFill(['created_at' => now()->subDay()])->save();

        $matches = Prescription::query()->unprocessedDuplicateToday($user->id, 'rx.pdf')->get();

        $this->assertCount(1, $matches);
        $this->assertTrue($matches->first()->is($match));
    }
}
