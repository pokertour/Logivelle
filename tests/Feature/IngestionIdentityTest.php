<?php

namespace Tests\Feature;

use App\HybridSignature;
use App\Livewire\Pipeline;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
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

    public function test_both_signatures_are_mandatory_and_replay_is_rejected(): void
    {
        if (! HybridSignature::available()) {
            $this->markTestSkipped('Requires OpenSSL 3.5');
        }
        $tmp = sys_get_temp_dir().'/pq-'.bin2hex(random_bytes(8));
        mkdir($tmp, 0700);
        try {
            $run = fn (...$args) => (new Process(['/usr/bin/openssl', ...$args]))->mustRun()->getOutput();
            $run('genpkey', '-algorithm', 'ML-DSA-65', '-out', "$tmp/key");
            $pub = substr($run('pkey', '-in', "$tmp/key", '-pubout', '-outform', 'DER'), 22);
            $panel = Livewire::test(Pipeline::class, ['project' => 1])->set('ingestMode', 'hybrid')->set('directKey', $this->public)
                ->call('saveIngestion')->assertHasErrors('pqKey')
                ->set('pqKey', base64_encode($pub))->call('saveIngestion')->assertHasNoErrors();
            $path = '/api/v1/events';
            $body = ['message' => 'Hybrid', 'level' => 'info'];
            $headers = $this->headersFor($path, $body);
            $this->postJson($path, $body, $headers)->assertUnauthorized();
            $msg = implode("\n", ['logivelle-hybrid-v1', $this->public, hash('sha256', $pub), 'logivelle-v1', 'POST', $path, 'application/json', hash('sha256', 'token'), $headers['X-Logivelle-Time'], $headers['X-Logivelle-Nonce'], hash('sha256', json_encode($body))]);
            file_put_contents("$tmp/message", $msg);
            $headers['X-Logivelle-Signature'] = bin2hex(sodium_crypto_sign_detached($msg, $this->secret));
            $this->postJson($path, $body, $headers)->assertUnauthorized();
            $headers['X-Logivelle-MLDSA65'] = base64_encode($run('pkeyutl', '-sign', '-inkey', "$tmp/key", '-rawin', '-in', "$tmp/message"));
            $this->postJson($path, $body, array_diff_key($headers, ['X-Logivelle-Signature' => 1]))->assertUnauthorized();
            $this->postJson($path, $body, ['X-Logivelle-MLDSA65' => base64_encode(random_bytes(3309))] + $headers)->assertUnauthorized();
            $this->postJson($path, $body, $headers)->assertCreated();
            $this->postJson($path, $body, $headers)->assertStatus(409);
            $this->assertDatabaseHas('events', ['source_auth' => 'hybrid', 'source_pq' => hash('sha256', $pub)]);
            $this->assertDatabaseCount('events', 1);
        } finally {
            foreach (glob("$tmp/*") as $file) {
                unlink($file);
            }
            rmdir($tmp);
        }
    }

    public function test_legacy_agent_cannot_submit_to_hybrid_stream(): void
    {
        DB::table('streams')->update(['ingest_mode' => 'hybrid', 'agents_only' => true]);
        DB::table('agents')->insert(['id' => 1, 'name' => 'old', 'digest' => hash('sha256', 'old')]);
        DB::table('agent_routes')->insert(['id' => 1, 'agent_id' => 1, 'source' => 's', 'stream_id' => 1, 'enabled' => true]);
        $this->withToken('old')->postJson('/api/v1/agents/1/logs/batch',['logs' => ['test']])->assertForbidden();
        $this->assertDatabaseCount('events',0);
    }

    public function test_signed_retry_requires_fresh_authentication_and_is_scoped_to_route(): void
    {
        DB::table('agents')->insert(['id'=>1, 'name'=>'edge', 'digest'=>hash('sha256', 'agent'), 'signing_key'=>$this->public]);
        DB::table('projects')->insert(['id'=>2, 'name'=>'Other']);
        DB::table('streams')->insert(['id'=>2, 'project_id'=>2, 'name'=>'Worker']);
        foreach ([1, 2] as $i) {
            DB::table('agent_routes')->insert(['id'=>$i, 'agent_id'=>1, 'stream_id'=>$i, 'source'=>'source'.$i]);
            $path = "/api/v1/agents/$i/logs/batch";
            $body = ['delivery_id'=>str_repeat('b', 32), 'logs'=>['same', 'same']];
            $headers = $this->headersFor($path, $body, 'agent');
            $this->postJson($path, $body, $headers)->assertCreated()->assertJsonPath('accepted', 2);
            $this->postJson($path, $body, $headers)->assertConflict();
            $this->postJson($path, $body, $this->headersFor($path, $body, 'agent'))->assertCreated();
            $this->assertDatabaseCount('events', 2 * $i);
        }
        DB::table('agent_routes')->where('id', 1)->delete();
        $this->assertDatabaseCount('delivery_receipts', 1);
    }
}
