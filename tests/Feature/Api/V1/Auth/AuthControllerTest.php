<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_registers_a_user_and_returns_a_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ikaro',
            'email' => 'ikaro@example.com',
            'password' => 'secret-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('abilities', ['*'])
            ->assertJsonPath('data.email', 'ikaro@example.com')
            ->assertJsonStructure(['token', 'token_type', 'abilities', 'data' => ['id', 'name', 'email']]);

        $this->assertDatabaseHas('users', ['email' => 'ikaro@example.com']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    #[Test]
    public function it_rejects_registration_with_a_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ikaro',
            'email' => 'taken@example.com',
            'password' => 'secret-password',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('email');
    }

    #[Test]
    public function it_rejects_registration_with_a_short_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ikaro',
            'email' => 'ikaro@example.com',
            'password' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('password');
    }

    #[Test]
    public function it_logs_in_with_valid_credentials(): void
    {
        User::factory()->create([
            'email' => 'ikaro@example.com',
            'password' => Hash::make('secret-password'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ikaro@example.com',
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('data.email', 'ikaro@example.com')
            ->assertJsonStructure(['token']);
    }

    #[Test]
    public function it_rejects_invalid_credentials_without_revealing_which_field_failed(): void
    {
        User::factory()->create([
            'email' => 'ikaro@example.com',
            'password' => Hash::make('secret-password'),
        ]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'ikaro@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();

        $unknownEmail = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();

        $this->assertSame(
            $wrongPassword->json('errors.email'),
            $unknownEmail->json('errors.email'),
        );
    }

    #[Test]
    public function the_me_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    #[Test]
    public function it_returns_the_authenticated_user_from_me(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email);
    }

    #[Test]
    public function it_exposes_a_stable_app_account_token_via_me(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->assertNull($user->app_account_token);

        $first = $this->getJson('/api/v1/auth/me')->assertOk();
        $token = $first->json('data.app_account_token');

        $this->assertNotNull($token);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $token);
        $this->assertSame($token, $user->fresh()->app_account_token);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.app_account_token', $token);
    }

    #[Test]
    public function logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $kept = $user->createToken('other-device', ['*']);
        $current = $user->createToken('mobile', ['*']);

        $this->withHeader('Authorization', 'Bearer '.$current->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $current->accessToken->getKey()]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $kept->accessToken->getKey()]);
    }
}
