<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Testing\StructuredResponseFake;
use Tests\TestCase;

final class PrescriptionsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_parses_an_upload_then_imports_the_reviewed_medications(): void
    {
        Storage::fake('local');
        config(['prism.providers.openai.api_key' => 'test-key']);
        Prism::fake([
            StructuredResponseFake::make()->withStructured([
                'medications' => [
                    ['name' => 'Metformin', 'dci' => 'metformin', 'dose' => '850 mg', 'form' => 'tablet', 'posology' => '2x/day'],
                ],
            ]),
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $component = Volt::test('pages.prescriptions.index')
            ->set('file', UploadedFile::fake()->createWithContent('guia.pdf', "%PDF-1.4\n%fake prescription content\n"))
            ->call('parse')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => 'parsed',
        ]);

        $component->call('confirm');

        $this->assertDatabaseHas('medications', [
            'user_id' => $user->id,
            'name' => 'Metformin',
            'source' => 'prescription',
            'dose' => '850 mg',
        ]);
        $this->assertDatabaseHas('prescriptions', ['user_id' => $user->id, 'status' => 'confirmed']);
    }

    #[Test]
    public function it_degrades_gracefully_without_an_api_key(): void
    {
        Storage::fake('local');
        config(['prism.providers.openai.api_key' => '']);

        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.prescriptions.index')
            ->set('file', UploadedFile::fake()->create('guia.pdf', 120, 'application/pdf'))
            ->call('parse')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => 'failed',
            'error' => 'no_api_key',
        ]);
        $this->assertDatabaseCount('medications', 0);
    }

    #[Test]
    public function it_blocks_a_same_file_upload_again_today_when_the_previous_is_unconfirmed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Prescription::factory()->for($user)->create(['original_filename' => 'guia.pdf', 'status' => 'parsed']);
        $this->actingAs($user);

        Volt::test('pages.prescriptions.index')
            ->set('file', UploadedFile::fake()->create('guia.pdf', 120, 'application/pdf'))
            ->call('parse')
            ->assertSet('parseError', __('You already uploaded this file today and it hasn\'t been imported yet. Delete the previous upload or finish reviewing it before uploading again.'));

        // The duplicate was rejected before a second row could be created.
        $this->assertDatabaseCount('prescriptions', 1);
    }

    #[Test]
    public function it_allows_re_upload_when_the_previous_same_file_was_confirmed(): void
    {
        Storage::fake('local');
        config(['prism.providers.openai.api_key' => '']);
        $user = User::factory()->create();
        Prescription::factory()->for($user)->create(['original_filename' => 'guia.pdf', 'status' => 'confirmed']);
        $this->actingAs($user);

        Volt::test('pages.prescriptions.index')
            ->set('file', UploadedFile::fake()->create('guia.pdf', 120, 'application/pdf'))
            ->call('parse');

        // Guard passed (prior was confirmed) so a fresh upload row was created.
        $this->assertDatabaseCount('prescriptions', 2);
    }

    #[Test]
    public function it_deletes_an_upload_record_for_the_owner_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = Prescription::factory()->for($user)->create();
        $theirs = Prescription::factory()->for($other)->create();
        $this->actingAs($user);

        Volt::test('pages.prescriptions.index')->call('deletePrescription', $mine->id);
        $this->assertDatabaseMissing('prescriptions', ['id' => $mine->id]);

        Volt::test('pages.prescriptions.index')->call('deletePrescription', $theirs->id);
        $this->assertDatabaseHas('prescriptions', ['id' => $theirs->id]);
    }
}
