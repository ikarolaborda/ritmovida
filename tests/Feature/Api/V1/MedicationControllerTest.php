<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Enums\MedicationCategoryEnum;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MedicationControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_medication_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/medications')->assertUnauthorized();
        $this->postJson('/api/v1/medications', [])->assertUnauthorized();
        $this->putJson('/api/v1/medications/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/medications/1')->assertUnauthorized();
    }

    #[Test]
    public function it_lists_the_users_medications_with_a_localized_category_label(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Medication::factory()->for($user)->hormonal()->create(['name' => 'Testosterone']);

        $this->withHeader('Accept-Language', str_replace('_', '-', app()->getLocale()))
            ->getJson('/api/v1/medications')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Testosterone')
            ->assertJsonPath('data.0.category', 'hormonal')
            ->assertJsonPath('data.0.category_label', MedicationCategoryEnum::Hormonal->label())
            ->assertJsonPath('data.0.active', true);
    }

    #[Test]
    public function it_only_lists_the_authenticated_users_medications(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        Medication::factory()->for($other)->create();

        $this->getJson('/api/v1/medications')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function it_can_filter_to_active_medications(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Medication::factory()->for($user)->create(['name' => 'Active one']);
        Medication::factory()->for($user)->inactive()->create(['name' => 'Stopped one']);

        $this->getJson('/api/v1/medications?active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active one');
    }

    #[Test]
    public function it_orders_active_medications_first_then_newest_started(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Medication::factory()->for($user)->inactive()->create(['name' => 'Old inactive', 'started_on' => '2020-01-01']);
        Medication::factory()->for($user)->create(['name' => 'Older active', 'started_on' => '2024-01-01']);
        Medication::factory()->for($user)->create(['name' => 'Newer active', 'started_on' => '2026-01-01']);

        $this->getJson('/api/v1/medications')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Newer active')
            ->assertJsonPath('data.1.name', 'Older active')
            ->assertJsonPath('data.2.name', 'Old inactive');
    }

    #[Test]
    public function it_creates_a_medication_with_a_server_forced_manual_source(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/medications', [
            'name' => 'Metformin',
            'category' => 'medication',
            'dose' => '500 mg',
            'source' => 'prescription',
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Metformin')
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.active', true);

        $this->assertDatabaseHas('medications', [
            'user_id' => $user->id,
            'name' => 'Metformin',
            'source' => 'manual',
            'active' => true,
        ]);
    }

    #[Test]
    public function it_validates_required_fields_on_create(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/medications', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'category']);
    }

    #[Test]
    public function it_rejects_an_unknown_category(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/medications', ['name' => 'X', 'category' => 'vitamin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('category');
    }

    #[Test]
    public function it_rejects_a_non_boolean_active(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/medications', ['name' => 'X', 'category' => 'medication', 'active' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('active');
    }

    #[Test]
    public function it_rejects_an_end_date_before_the_start_date(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/medications', [
            'name' => 'X',
            'category' => 'medication',
            'started_on' => '2026-05-01',
            'ended_on' => '2026-04-01',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('ended_on');
    }

    #[Test]
    public function it_rejects_an_out_of_range_limit(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/medications?limit=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('limit');

        $this->getJson('/api/v1/medications?limit=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('limit');
    }

    #[Test]
    public function it_updates_a_medication_and_can_clear_a_nullable_field(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($user)->create(['name' => 'Old', 'dci' => 'levothyroxine sodium']);

        $this->putJson('/api/v1/medications/'.$medication->id, [
            'name' => 'New name',
            'category' => 'supplement',
            'dci' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New name')
            ->assertJsonPath('data.category', 'supplement')
            ->assertJsonPath('data.dci', null);

        $this->assertDatabaseHas('medications', [
            'id' => $medication->id,
            'name' => 'New name',
            'dci' => null,
        ]);
    }

    #[Test]
    public function it_does_not_mutate_source_on_update(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($user)->create(['source' => 'prescription']);

        $this->putJson('/api/v1/medications/'.$medication->id, [
            'name' => 'Renamed',
            'category' => 'medication',
            'source' => 'manual',
        ])
            ->assertOk()
            ->assertJsonPath('data.source', 'prescription');
    }

    #[Test]
    public function it_toggles_a_medication_inactive(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($user)->create(['active' => true]);

        $this->putJson('/api/v1/medications/'.$medication->id, [
            'name' => $medication->name,
            'category' => $medication->category->value,
            'active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.active', false);
    }

    #[Test]
    public function it_does_not_update_another_users_medication(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($other)->create();

        $this->putJson('/api/v1/medications/'.$medication->id, ['name' => 'Hacked', 'category' => 'medication'])
            ->assertNotFound();
    }

    #[Test]
    public function it_deletes_a_medication(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($user)->create();

        $this->deleteJson('/api/v1/medications/'.$medication->id)->assertNoContent();

        $this->assertDatabaseMissing('medications', ['id' => $medication->id]);
    }

    #[Test]
    public function it_does_not_delete_another_users_medication(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $medication = Medication::factory()->for($other)->create();

        $this->deleteJson('/api/v1/medications/'.$medication->id)->assertNotFound();

        $this->assertDatabaseHas('medications', ['id' => $medication->id]);
    }
}
