<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Push;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SendTestPushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    #[Test]
    public function it_reports_delivery_for_a_users_devices(): void
    {
        $this->configurePush();
        Http::fake(['api.sandbox.push.apple.com/*' => Http::response('', 200)]);

        $user = User::factory()->create();
        DeviceToken::factory()->for($user)->create();

        $this->artisan('push:test', ['user' => $user->email])
            ->expectsOutputToContain('Delivered to 1 of 1')
            ->assertSuccessful();
    }

    #[Test]
    public function it_fails_when_the_user_has_no_devices(): void
    {
        $this->configurePush();

        $user = User::factory()->create();

        $this->artisan('push:test', ['user' => $user->email])->assertFailed();
    }

    #[Test]
    public function it_fails_for_an_unknown_user(): void
    {
        $this->configurePush();

        $this->artisan('push:test', ['user' => 'nobody@example.test'])->assertFailed();
    }

    #[Test]
    public function it_fails_when_push_is_disabled(): void
    {
        config(['heartbeat.push.apns' => ['enabled' => false, 'environment' => 'sandbox', 'key_id' => null, 'team_id' => null, 'bundle_id' => null, 'private_key' => null, 'private_key_path' => null]]);

        $user = User::factory()->create();
        DeviceToken::factory()->for($user)->create();

        $this->artisan('push:test', ['user' => $user->email])->assertFailed();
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
