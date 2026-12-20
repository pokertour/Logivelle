<?php

namespace Tests\Feature;

use App\Livewire\Pipeline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class IngestionIdentityTest extends TestCase
{
    use RefreshDatabase;

    private string $secret;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->public = bin2hex(sodium_crypto_sign_publickey($pair));
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'Web', 'digest' => hash('sha256', 'token')]);
    }

    private function headersFor(string $path, array $data, string $token = 'token', int $offset = 0): array
    {
        $ts = (string) (now()->timestamp + $offset);
        $nonce = bin2hex(random_bytes(16));
        $msg = implode("\n", ['logivelle-v1', 'POST', $path, 'application/json', hash('sha256', $token), $ts, $nonce, hash('sha256', json_encode($data))]);

        return ['Authorization' => 'Bearer '.$token, 'X-Logivelle-Time' => $ts, 'X-Logivelle-Nonce' => $nonce, 'X-Logivelle-Signature' => bin2hex(sodium_crypto_sign_detached($msg, $this->secret))];
    }

    public function test_agent_enrollment_is_single_use_and_rotation_revokes_signatures(): void
    {
        $this->post('/admin/agents', ['action' => 'create', 'name' => 'test'])->assertRedirect();
        $token = decrypt(session('agent_key'));
        $path = '/api/v1/agents/enroll';
        $data = ['public_key' => $this->public];
        $this->postJson($path, $data, $this->headersFor($path, $data, $token))->assertNoContent();
        $this->postJson($path, $data, $this->headersFor($path, $data, $token))->assertUnauthorized();
        $id = 'lv_id_'.hash('sha256', $token);
        $sync = '/api/v1/agents/sync';
        $body = ['sources' => [], 'queued' => 0, 'dropped' => 0, 'version' => '0.5.0'];
        $this->postJson($sync, $body, ['Authorization' => 'Bearer '.$id])->assertUnauthorized();
        $this->postJson($sync, $body, $this->headersFor($sync, $body, $id))->assertOk();
        $this->post('/admin/agents', ['action' => 'rotate', 'agent' => 1])->assertRedirect();
        $this->postJson($sync, $body, $this->headersFor($sync, $body, $id))->assertUnauthorized();
        $token = decrypt(session('agent_key'));
        $this->travel(61)->minutes();
        $this->postJson($path, $data, $this->headersFor($path, $data, $token))->assertUnauthorized();
    }

    public function test_signed_policy_and_provenance(): void
    {
        $panel = Livewire::test(Pipeline::class, ['project' => 1])->set('ingestMode', 'signed')
            ->set('directKey', $this->public)->set('sourceNetworks', '127.0.0.1/33')->call('saveIngestion')->assertHasErrors('sourceNetworks')
            ->set('sourceNetworks', '127.0.0.1/32, ::1')->call('saveIngestion')->assertHasNoErrors();
        $path = '/api/v1/events';
        $body = ['message' => 'event', 'level' => 'info'];
        $h = $this->headersFor($path, $body);
        $this->postJson($path, ['message' => 'changed'], $h)->assertUnauthorized();
        $this->postJson($path, $body, $this->headersFor($path, $body, 'token', -121))->assertUnauthorized();
        $this->postJson($path, $body, ['Authorization' => 'Bearer token'])->assertUnauthorized();
        $this->postJson($path, $body, $h)->assertCreated();
        $this->postJson($path, $body, $h)->assertStatus(409);
        $this->assertDatabaseHas('events', ['source_auth' => 'signed', 'source_ip' => '127.0.0.1', 'source_key' => hash('sha256', hex2bin($this->public))]);
        $this->assertDatabaseHas('notices', ['kind' => 'Ingestion authentication alert']);
        $panel->set('agentsOnly', true)->call('saveIngestion')->assertHasNoErrors();
        $this->postJson($path, $body, $this->headersFor($path, $body))->assertForbidden();
        $this->assertDatabaseCount('events', 1);
    }

    public function test_strict_requires_a_verified_peer_and_allowed_network(): void
    {
        $cert = str_repeat('a', 64);
        DB::table('streams')->update(['ingest_mode' => 'strict', 'client_cert' => $cert, 'signing_key' => $this->public]);
        $path = '/api/v1/events';
        $data = ['message' => 'event', 'level' => 'info'];
        $proxy = ['X-Logivelle-Client-SHA256' => $cert, 'X-Logivelle-Client-IP' => '192.0.2.1'];
        $this->postJson($path, $data, $this->headersFor($path, $data) + $proxy)->assertForbidden();
        config(['instance.ingest_proxies' => '127.0.0.1', 'instance.ingest_proxy_secret' => str_repeat('b', 32)]);
        $this->postJson($path, $data, $this->headersFor($path, $data) + $proxy)->assertForbidden();
        $proxy['X-Logivelle-Proxy'] = str_repeat('b', 32);
        DB::table('streams')->update(['source_networks' => '192.0.2.0/24']);
        $this->postJson($path, $data, $this->headersFor($path, $data) + $proxy)->assertCreated();
        $this->assertDatabaseHas('events', ['source_auth' => 'mtls', 'source_ip' => '192.0.2.1']);
        $proxy['X-Logivelle-Client-IP'] = '192.0.3.1';
        $this->postJson($path, $data, $this->headersFor($path, $data) + $proxy)->assertForbidden();
    }

    public function test_admin_cannot_change_another_projects_policy(): void
    {
        $manager = User::factory()->create(['admin' => false]);
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $manager->id, 'role' => 'admin']);
        DB::table('projects')->insert(['id' => 2, 'name' => 'Other']);
        DB::table('streams')->insert(['id' => 2, 'project_id' => 2, 'name' => 'Other']);
        $this->actingAs($manager);
        Livewire::test(Pipeline::class, ['project' => 1])->set('stream', 2)->set('agentsOnly', true)
            ->call('saveIngestion')->assertStatus(404);
        $this->assertDatabaseHas('streams', ['id' => 2, 'agents_only' => false]);
        DB::table('members')->where('user_id', $manager->id)->update(['role' => 'reader']);
        Livewire::test(Pipeline::class, ['project' => 1])->set('agentsOnly', true)
            ->call('saveIngestion')->assertForbidden();
    }
}
