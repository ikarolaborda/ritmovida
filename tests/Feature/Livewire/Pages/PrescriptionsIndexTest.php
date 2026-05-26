<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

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
            ->call('upload')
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
            ->call('upload')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prescriptions', [
            'user_id' => $user->id,
            'status' => 'failed',
            'error' => 'no_api_key',
        ]);
        $this->assertDatabaseCount('medications', 0);
    }
}
