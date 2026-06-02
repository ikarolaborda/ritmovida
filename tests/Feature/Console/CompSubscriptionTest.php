<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CompSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_grants_a_comp_and_entitles_the_user(): void
    {
        $user = User::factory()->create();

        $this->artisan('subscriptions:comp', ['--user-id' => $user->id, '--force' => true])
            ->assertSuccessful();

        $user->refresh();
        $this->assertNotNull($user->subscription_comped_at);
        $this->assertTrue($user->isComped());

        $plan = app(EntitlementService::class)->planState($user);
        $this->assertTrue($plan->entitled);
        $this->assertSame('comp', $plan->source);
    }

    #[Test]
    public function it_revokes_a_comp(): void
    {
        $user = User::factory()->create(['subscription_comped_at' => now()]);

        $this->artisan('subscriptions:comp', ['--email' => $user->email, '--revoke' => true, '--force' => true])
            ->assertSuccessful();

        $user->refresh();
        $this->assertNull($user->subscription_comped_at);
        $this->assertFalse(app(EntitlementService::class)->hasActiveEntitlement($user));
    }

    #[Test]
    public function it_is_a_no_op_when_already_comped(): void
    {
        $user = User::factory()->create(['subscription_comped_at' => now()->subDay()]);
        $original = $user->subscription_comped_at;

        $this->artisan('subscriptions:comp', ['--user-id' => $user->id, '--force' => true])
            ->expectsOutputToContain('already comped')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue($original->equalTo($user->subscription_comped_at));
    }

    #[Test]
    public function it_requires_exactly_one_identifier(): void
    {
        $user = User::factory()->create();

        $this->artisan('subscriptions:comp', ['--user-id' => $user->id, '--email' => $user->email, '--force' => true])
            ->assertFailed();

        $this->artisan('subscriptions:comp', ['--force' => true])
            ->assertFailed();
    }
}
