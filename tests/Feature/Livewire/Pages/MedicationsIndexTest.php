<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire\Pages;

use App\Models\Medication;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MedicationsIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_medication(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Volt::test('pages.medications.index')
            ->set('name', 'Testosterone')
            ->set('category', 'hormonal')
            ->set('dose', '100 mg')
            ->set('posology', 'weekly')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('medications', [
            'user_id' => $user->id,
            'name' => 'Testosterone',
            'category' => 'hormonal',
            'dose' => '100 mg',
            'source' => 'manual',
        ]);
    }

    #[Test]
    public function it_updates_an_existing_medication(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $medication = Medication::factory()->for($user)->create(['name' => 'Old name']);

        Volt::test('pages.medications.index')
            ->call('edit', $medication->id)
            ->assertSet('name', 'Old name')
            ->set('name', 'New name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('New name', $medication->fresh()->name);
        $this->assertDatabaseCount('medications', 1);
    }

    #[Test]
    public function it_deletes_a_medication(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $medication = Medication::factory()->for($user)->create();

        Volt::test('pages.medications.index')->call('delete', $medication->id);

        $this->assertDatabaseMissing('medications', ['id' => $medication->id]);
    }

    #[Test]
    public function it_cannot_delete_another_users_medication(): void
    {
        $medication = Medication::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->expectException(ModelNotFoundException::class);

        Volt::test('pages.medications.index')->call('delete', $medication->id);
    }

    #[Test]
    public function it_truncates_a_long_medication_name_and_keeps_the_full_name_in_a_tooltip(): void
    {
        $user = User::factory()->create();
        $longName = 'SAW PALMETTO 160 MG PYGEUM AFRICANUM 50 MG RESVERATROL 90 CAPSULAS';
        Medication::factory()->for($user)->create(['name' => $longName]);
        $this->actingAs($user);

        Volt::test('pages.medications.index')
            ->assertSeeHtml('truncate')
            ->assertSeeHtml('title="'.$longName.'"');
    }
}
