<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Push;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PushNotifierTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_prunes_terminal_tokens_and_touches_successful_ones(): void
    {
        $this->configurePush();

        $user = User::factory()->create();
        $good = DeviceToken::factory()->for($user)->create(['token' => 'good-token', 'last_used_at' => null]);
        $dead = DeviceToken::factory()->for($user)->create(['token' => 'dead-token']);

        Http::fake([
            'api.sandbox.push.apple.com/3/device/good-token' => Http::response('', 200),
            'api.sandbox.push.apple.com/3/device/dead-token' => Http::response(['reason' => 'Unregistered'], 410),
        ]);

        app(PushNotifier::class)->notify($user, 'Title', 'Body');

        $this->assertDatabaseMissing('device_tokens', ['id' => $dead->id]);
        $this->assertDatabaseHas('device_tokens', ['id' => $good->id]);
        $this->assertNotNull($good->fresh()->last_used_at);
    }

    #[Test]
    public function it_does_nothing_when_push_is_inactive(): void
    {
        Http::fake();
        config(['heartbeat.push.apns' => ['enabled' => false, 'environment' => 'sandbox', 'key_id' => null, 'team_id' => null, 'bundle_id' => null, 'private_key' => null, 'private_key_path' => null]]);

        $user = User::factory()->create();
        DeviceToken::factory()->for($user)->create();

        app(PushNotifier::class)->notify($user, 'Title', 'Body');

        Http::assertNothingSent();
        $this->assertDatabaseCount('device_tokens', 1);
    }

    private function configurePush(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $privatePem);

        config(['heartbeat.push.apns' => [
            'enabled' => true,
            'environment' => 'sandbox',
            'key_id' => 'H64GLTPARA',
            'team_id' => '5CTFTMBYWZ',
            'bundle_id' => 'aerolambda.tech.heartbeatapp',
            'private_key' => $privatePem,
            'private_key_path' => null,
        ]]);
    }
}
