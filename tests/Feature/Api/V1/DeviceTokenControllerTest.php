<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DeviceTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_device_token_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/device-tokens', ['token' => 'abc'])->assertUnauthorized();
    }

    #[Test]
    public function it_registers_a_device_token_for_the_user_and_normalizes_it(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/device-tokens', ['token' => '  AB12CD34  ', 'platform' => 'ios'])
            ->assertNoContent();

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'ab12cd34',
            'platform' => 'ios',
        ]);
    }

    #[Test]
    public function it_reassigns_an_existing_token_to_the_current_user_without_duplicating(): void
    {
        $owner = User::factory()->create();
        DeviceToken::factory()->for($owner)->create(['token' => 'shared-token']);

        $newUser = User::factory()->create();
        Sanctum::actingAs($newUser);

        $this->postJson('/api/v1/device-tokens', ['token' => 'shared-token'])->assertNoContent();

        $this->assertSame(1, DeviceToken::query()->where('token', 'shared-token')->count());
        $this->assertDatabaseHas('device_tokens', ['token' => 'shared-token', 'user_id' => $newUser->id]);
    }

    #[Test]
    public function it_validates_the_token_is_required(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/device-tokens', [])->assertJsonValidationErrorFor('token');
    }

    #[Test]
    public function it_removes_device_tokens_when_the_user_is_deleted(): void
    {
        $user = User::factory()->create();
        DeviceToken::factory()->for($user)->create(['token' => 'to-be-cascaded']);

        $user->delete();

        $this->assertDatabaseMissing('device_tokens', ['token' => 'to-be-cascaded']);
    }
}
