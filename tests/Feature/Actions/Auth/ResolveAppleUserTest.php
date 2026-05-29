<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Auth;

use App\Actions\Auth\ResolveAppleUser;
use App\Exceptions\AppleEmailCollisionException;
use App\Models\User;
use App\Services\Auth\AppleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResolveAppleUserTest extends TestCase
{
    use RefreshDatabase;

    private function resolve(AppleIdentity $identity, ?string $name = null): User
    {
        return app(ResolveAppleUser::class)->execute($identity, $name);
    }

    #[Test]
    public function it_returns_the_existing_user_matched_by_sub(): void
    {
        $user = User::factory()->create(['apple_user_id' => 'sub-1']);

        $resolved = $this->resolve(new AppleIdentity('sub-1'));

        $this->assertTrue($resolved->is($user));
        $this->assertFalse($resolved->wasRecentlyCreated);
    }

    #[Test]
    public function it_links_a_verified_non_relay_email_to_an_existing_account(): void
    {
        $account = User::factory()->create(['email' => 'real@example.com', 'apple_user_id' => null]);

        $resolved = $this->resolve(new AppleIdentity('sub-2', 'real@example.com', emailVerified: true, isPrivateEmail: false));

        $this->assertTrue($resolved->is($account));
        $this->assertSame('sub-2', $resolved->apple_user_id);
        $this->assertNotNull($resolved->email_verified_at);
        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function it_rejects_linking_an_unverified_email(): void
    {
        User::factory()->create(['email' => 'real@example.com', 'apple_user_id' => null]);

        $this->expectException(AppleEmailCollisionException::class);
        $this->resolve(new AppleIdentity('sub-3', 'real@example.com', emailVerified: false, isPrivateEmail: false));
    }

    #[Test]
    public function it_rejects_linking_a_private_relay_email(): void
    {
        User::factory()->create(['email' => 'relay@privaterelay.appleid.com', 'apple_user_id' => null]);

        $this->expectException(AppleEmailCollisionException::class);
        $this->resolve(new AppleIdentity('sub-4', 'relay@privaterelay.appleid.com', emailVerified: true, isPrivateEmail: true));
    }

    #[Test]
    public function it_rejects_when_the_matched_account_is_already_linked_to_a_different_apple_id(): void
    {
        User::factory()->create(['email' => 'real@example.com', 'apple_user_id' => 'other-sub']);

        $this->expectException(AppleEmailCollisionException::class);
        $this->resolve(new AppleIdentity('sub-5', 'real@example.com', emailVerified: true, isPrivateEmail: false));
    }

    #[Test]
    public function it_absorbs_a_real_verified_email_for_a_synthetic_apple_user(): void
    {
        $user = User::factory()->create([
            'apple_user_id' => 'sub-6',
            'email' => 'sub-6'.User::SYNTHETIC_APPLE_EMAIL_SUFFIX,
        ]);

        $resolved = $this->resolve(new AppleIdentity('sub-6', 'real6@example.com', emailVerified: true, isPrivateEmail: false));

        $this->assertTrue($resolved->is($user));
        $this->assertSame('real6@example.com', $resolved->fresh()->email);
    }

    #[Test]
    public function it_does_not_absorb_an_email_already_owned_by_another_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $appleUser = User::factory()->create([
            'apple_user_id' => 'sub-7',
            'email' => 'sub-7'.User::SYNTHETIC_APPLE_EMAIL_SUFFIX,
        ]);

        $resolved = $this->resolve(new AppleIdentity('sub-7', 'taken@example.com', emailVerified: true, isPrivateEmail: false));

        $this->assertTrue($resolved->is($appleUser));
        $this->assertSame('sub-7'.User::SYNTHETIC_APPLE_EMAIL_SUFFIX, $resolved->fresh()->email);
    }

    #[Test]
    public function it_creates_a_new_user_when_nothing_matches(): void
    {
        $resolved = $this->resolve(new AppleIdentity('sub-8', 'fresh@example.com', emailVerified: true, isPrivateEmail: false), 'Fresh');

        $this->assertTrue($resolved->wasRecentlyCreated);
        $this->assertSame('sub-8', $resolved->apple_user_id);
        $this->assertSame('fresh@example.com', $resolved->email);
        $this->assertFalse($resolved->hasChosenPassword());
    }
}
