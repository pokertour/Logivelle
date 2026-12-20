<?php

namespace Tests\Feature;

use App\Alerts;
use App\BrowserPush;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_device_registration_and_encrypted_delivery(): void
    {
        $this->withoutVite();
        DB::table('projects')->insert(['id' => 1, 'name' => 'Private app']);
        $user = User::factory()->create();
        $data = ['project_id' => 1, 'device' => 'My phone', 'critical' => true, 'monitor_alerts' => true,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/test123',
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]];
        $this->postJson('/notifications/push', $data)->assertUnauthorized();
        $this->actingAs($user)->postJson('/notifications/push', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['admin' => true]));
        foreach (['https://localhost/a', 'https://fcm.googleapis.com@localhost/a', 'https://evil.example/', 'http://fcm.googleapis.com/a'] as $url) {
            $this->postJson('/notifications/push', ['endpoint' => $url] + $data)->assertUnprocessable();
        }
        $this->postJson('/notifications/push', $data)->assertOk();
        $this->postJson('/notifications/push', $data)->assertOk();
        $this->assertDatabaseCount('subscriptions', 1);
        $sub = DB::table('subscriptions')->first();
        $this->assertStringNotContainsString('test123', $sub->settings);
        $this->get('/notifications')->assertOk()->assertSee('My phone')->assertDontSee('test123')->assertDontSee(BrowserPush::keys()['privateKey']);
        Alerts::queue(1, false);
        $this->assertDatabaseCount('deliveries', 0);
        Alerts::queue(1, true);
        $this->assertDatabaseCount('deliveries', 1);
        $mock = new MockHandler([new Response(201), new Response(410)]);
        $client = new Client(['handler' => $mock]);
        $push = new BrowserPush;
        $this->assertTrue($push->deliver($sub, decrypt($sub->settings), 'Sample alert', false, $client));
        $sent = $mock->getLastRequest();
        $this->assertSame('aes128gcm', $sent->getHeaderLine('Content-Encoding'));
        $this->assertStringContainsString('vapid', $sent->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString('Sample alert', (string) $sent->getBody());
        $this->actingAs($user)->post('/notifications/'.$sub->id.'/test')->assertNotFound();
        $this->assertFalse($push->deliver($sub, decrypt($sub->settings), 'Expired', false, $client));
        $this->assertDatabaseCount('subscriptions',0);
    }
}
