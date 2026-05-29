<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Auth;

use App\Exceptions\AppleAuthException;
use App\Models\User;
use App\Services\Auth\AppleIdentity;
use App\Services\Auth\AppleIdentityVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppleAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_user_for_a_new_apple_identity(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('apple-sub-1', 'new@example.com'));

        $this->postJson('/api/v1/auth/apple', ['identity_token' => 'tok', 'nonce' => 'n', 'name' => 'Ada'])
            ->assertCreated()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonStructure(['data' => ['id'], 'token', 'token_type', 'abilities']);

        $this->assertDatabaseHas('users', ['apple_user_id' => 'apple-sub-1', 'name' => 'Ada']);
    }

    #[Test]
    public function it_logs_in_an_existing_apple_user(): void
    {
        $user = User::factory()->create();
        $user->apple_user_id = 'apple-sub-2';
        $user->save();

        $this->fakeVerifierReturning(new AppleIdentity('apple-sub-2', null));

        $this->postJson('/api/v1/auth/apple', ['identity_token' => 'tok', 'nonce' => 'n'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertSame(1, User::query()->where('apple_user_id', 'apple-sub-2')->count());
    }

    #[Test]
    public function it_refuses_to_silently_link_apple_to_an_existing_email_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->fakeVerifierReturning(new AppleIdentity('apple-sub-3', 'taken@example.com'));

        $this->postJson('/api/v1/auth/apple', ['identity_token' => 'tok', 'nonce' => 'n'])
            ->assertStatus(409);

        $this->assertDatabaseMissing('users', ['apple_user_id' => 'apple-sub-3']);
    }

    #[Test]
    public function it_rejects_an_invalid_token(): void
    {
        $this->app->bind(AppleIdentityVerifier::class, fn (): AppleIdentityVerifier => new class implements AppleIdentityVerifier
        {
            public function verify(string $identityToken, string $rawNonce, ?string $expectedAudience = null): AppleIdentity
            {
                throw new AppleAuthException('invalid');
            }
        });

        $this->postJson('/api/v1/auth/apple', ['identity_token' => 'bad', 'nonce' => 'n'])
            ->assertUnauthorized();
    }

    #[Test]
    public function it_requires_an_identity_token_and_nonce(): void
    {
        $this->postJson('/api/v1/auth/apple', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_token', 'nonce']);
    }

    private function fakeVerifierReturning(AppleIdentity $identity): void
    {
        $this->app->bind(AppleIdentityVerifier::class, fn (): AppleIdentityVerifier => new class($identity) implements AppleIdentityVerifier
        {
            public function __construct(private readonly AppleIdentity $identity) {}

            public function verify(string $identityToken, string $rawNonce, ?string $expectedAudience = null): AppleIdentity
            {
                return $this->identity;
            }
        });
    }
}
