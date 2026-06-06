<?php

declare(strict_types=1);

namespace Tests\Feature\Push;

use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SilentPushTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_sends_a_content_available_background_push_for_the_eod_sync(): void
    {
        $this->configureApns();
        Http::fake(['*' => Http::response('', 200)]);

        $user = User::factory()->create();
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'device-1']);

        (new SendPushNotification(
            userId: $user->id,
            title: '',
            body: '',
            data: ['type' => 'healthkit_eod_sync'],
            silent: true,
        ))->handle(app(PushNotifier::class));

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return str_contains($request->url(), '/3/device/device-1')
                && ($body['aps']['content-available'] ?? null) === 1
                && ! isset($body['aps']['alert'])
                && ! isset($body['aps']['sound'])
                && ($body['type'] ?? null) === 'healthkit_eod_sync'
                && $request->header('apns-push-type')[0] === 'background'
                && $request->header('apns-priority')[0] === '5';
        });
    }

    private function configureApns(): void
    {
        openssl_pkey_export(
            openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']),
            $pem,
        );

        config()->set('heartbeat.push.apns', [
            'enabled' => true,
            'environment' => 'sandbox',
            'key_id' => 'TESTKEYID0',
            'team_id' => 'TESTTEAM00',
            'bundle_id' => 'aerolambda.tech.heartbeatapp',
            'private_key' => $pem,
            'private_key_path' => null,
        ]);
    }
}
