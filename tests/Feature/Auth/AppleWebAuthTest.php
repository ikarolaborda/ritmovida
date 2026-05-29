<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Exceptions\AppleAuthException;
use App\Models\User;
use App\Services\Auth\AppleIdentity;
use App\Services\Auth\AppleIdentityVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AppleWebAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.apple.web_client_id', 'aerolambda.tech.heartbeat.web');
        config()->set('services.apple.redirect_url', 'https://heartbeat.test/auth/apple/callback');
    }

    #[Test]
    public function it_redirects_to_apple_with_a_decryptable_state(): void
    {
        $target = (string) $this->get(route('auth.apple.redirect'))->headers->get('Location');

        $this->assertStringStartsWith('https://appleid.apple.com/auth/authorize?', $target);
        $this->assertStringContainsString('client_id=aerolambda.tech.heartbeat.web', $target);
        $this->assertStringContainsString('response_mode=form_post', $target);

        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        $decoded = json_decode(Crypt::decryptString($query['state']), true);

        $this->assertIsString($decoded['n']);
        $this->assertIsInt($decoded['t']);
    }

    #[Test]
    public function it_returns_404_when_the_web_client_id_is_not_configured(): void
    {
        config()->set('services.apple.web_client_id', null);

        $this->get(route('auth.apple.redirect'))->assertNotFound();
    }

    #[Test]
    public function it_logs_in_an_existing_apple_user(): void
    {
        $user = User::factory()->create(['apple_user_id' => 'web-sub-1']);
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-1', null));

        $this->post(route('auth.apple.callback'), ['state' => $this->state(), 'id_token' => 'signed'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function it_creates_a_new_user_on_first_apple_sign_in(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-2', 'new@example.com'));

        $this->post(route('auth.apple.callback'), ['state' => $this->state(), 'id_token' => 'signed'])
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', ['apple_user_id' => 'web-sub-2', 'email' => 'new@example.com']);
        $this->assertAuthenticated();
    }

    #[Test]
    public function it_does_not_silently_link_an_existing_email_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-3', 'taken@example.com'));

        $this->post(route('auth.apple.callback'), ['state' => $this->state(), 'id_token' => 'signed'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['apple_user_id' => 'web-sub-3']);
    }

    #[Test]
    public function it_rejects_a_tampered_or_foreign_state(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-4', null));

        $this->post(route('auth.apple.callback'), ['state' => 'not-a-valid-encrypted-blob', 'id_token' => 'signed'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    #[Test]
    public function it_rejects_an_expired_state(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-5', null));

        $expired = Crypt::encryptString((string) json_encode([
            'v' => 1,
            'n' => 'a-raw-nonce',
            't' => now()->subSeconds(700)->timestamp,
        ]));

        $this->post(route('auth.apple.callback'), ['state' => $expired, 'id_token' => 'signed'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    #[Test]
    public function it_rejects_a_malformed_state_payload(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-6', null));

        // Decryptable, but missing the required `n`/`t` fields.
        $malformed = Crypt::encryptString((string) json_encode(['hello' => 'world']));

        $this->post(route('auth.apple.callback'), ['state' => $malformed, 'id_token' => 'signed'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    #[Test]
    public function it_rejects_a_missing_id_token(): void
    {
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-7', null));

        $this->post(route('auth.apple.callback'), ['state' => $this->state()])
            ->assertRedirect(route('login'));

        $this->assertGuest();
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

        $this->post(route('auth.apple.callback'), ['state' => $this->state(), 'id_token' => 'bad'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    #[Test]
    public function it_logs_in_idempotently_on_replay_within_ttl(): void
    {
        // Stateless state has no server-side single-use; replaying a captured callback within the
        // TTL must only re-log in the SAME user (accepted residual risk).
        $user = User::factory()->create(['apple_user_id' => 'web-sub-8']);
        $this->fakeVerifierReturning(new AppleIdentity('web-sub-8', null));

        $state = $this->state();

        $this->post(route('auth.apple.callback'), ['state' => $state, 'id_token' => 'signed'])
            ->assertRedirect(route('dashboard'));

        $this->app['auth']->guard()->logout();

        $this->post(route('auth.apple.callback'), ['state' => $state, 'id_token' => 'signed'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->where('apple_user_id', 'web-sub-8')->count());
    }

    private function state(): string
    {
        return Crypt::encryptString((string) json_encode([
            'v' => 1,
            'n' => 'a-raw-nonce',
            't' => now()->timestamp,
        ]));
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
