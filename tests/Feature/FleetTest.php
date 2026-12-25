<?php

namespace Tests\Feature;

use App\AgentSettings;
use App\CollectorDiagnostics;
use App\Fleet;
use App\Instance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FleetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]))->withSession(['auth.password_confirmed_at' => time()]);
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project'.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Stream'.$i]);
            DB::table('agents')->insert(['id' => $i, 'name' => 'Agent'.$i, 'digest' => hash('sha256', 'key'.$i), 'version' => '0.5.0', 'updater' => true]);
            DB::table('agent_routes')->insert(['id' => $i, 'agent_id' => 1, 'source' => 'source'.$i, 'stream_id' => $i]);
        }
    }

    public function test_operations_windows_and_wave_gate():void
    {
        $this->freezeTime();
        $this->get('/admin/fleet')->assertOk();
        $desk=\Livewire\Livewire::test(\App\Livewire\FleetDesk::class)->set('group','edge')->call('save');
        $desk->set('host',2)->set('group','edge')->set('wave',2)->call('save');
        $release=['version'=>'0.15.0','bundle'=>'test','attestation'=>'test'];
        Instance::put('agent_release',$release);
        $desk->call('deploy','0.15.0','edge')->assertHasNoErrors();
        $agent=DB::table('agents')->find(2);
        $this->assertNull(Fleet::sync($agent,[]));
        DB::table('agents')->where('id',1)->update(['version'=>'0.15.0','seen'=>now()]);
        $job=Fleet::pending(1)->first();
        Fleet::finish($job,'failed');
        $this->assertNull(Fleet::sync($agent,[]));
        DB::table('agent_jobs')->where('agent_id',1)->update(['state'=>'success']);
        $desk->set('start',(now()->hour+1)%24)->call('save');
        $this->assertNull(Fleet::sync($agent,[]));
        $desk->set('start',now()->hour)->call('save');
        $this->assertSame('update',Fleet::sync($agent,[])['kind']);
        DB::table('agents')->where('id',1)->update(['reported_config'=>json_encode(['used'=>40,'ceiling'=>100,'values'=>['buffer_percent'=>50]])]);
        \App\Waves::sample();
        $this->assertEquals(50,\App\Waves::history(1)->first()->capacity);
        $desk->set('host',1)->call('probe',1)->assertSee('80%');
        $this->actingAs(User::factory()->create())->get('/admin/fleet')->assertForbidden();
    }

    private function sync($extra = [])
    {
        return $this->withToken('key1')->postJson('/api/v1/agents/sync', $extra + ['version' => '0.5.0', 'updater' => true, 'sources' => ['source1'], 'queued' => 0, 'dropped' => 0]);
    }

    public function test_update_selector_requires_signed_bundle_and_ready_updater(): void
    {
        DB::table('agents')->where('id', 1)->update(['updater' => false]);
        Instance::put('agent_release', ['version' => '0.5.1']);
        $html = $this->get('/admin/agents')->assertOk()->assertSee('0.5.0')->getContent();
        $this->assertSame(2, preg_match_all('/<input type="checkbox" name="ids\[\]"[^>]*disabled/', $html));
        Instance::put('agent_release', ['version' => '0.5.1', 'bundle' => 'a', 'attestation' => 'b']);
        $html = $this->get('/admin/agents')->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/<input type="checkbox" name="ids\[\]"[^>]*disabled/', $html));
    }

    public function test_scoped_actions_and_isolation()
    {
        $member = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $member->id, 'role' => 'reader']);
        $this->actingAs($member)->get('/1/agents')->assertOk()->assertSee('source1')->assertDontSee('source2')->assertDontSee('Agent2')->assertDontSee('name="route"', false);
        $this->get('/2/agents')->assertForbidden();
        $post = fn ($action, $route = 1) => $this->post('/1/agents', ['agent' => 1, 'route' => $route, 'action' => $action, 'stream' => 2]);
        $post('reload')->assertForbidden();
        DB::table('members')->update(['role' => 'developer']);
        $post('diagnose')->assertRedirect();
        $post('reload')->assertRedirect();
        $post('pause')->assertForbidden();
        $this->assertDatabaseHas('agent_routes', ['id' => 1, 'probe' => 1, 'generation' => 1]);
        DB::table('members')->update(['role' => 'admin']);
        $post('pause', 2)->assertForbidden();
        $post('move')->assertForbidden();
        $post('pause')->assertForbidden();
        $post('restart')->assertForbidden();
        $this->post('/admin/agents/deploy', ['action' => 'deploy', 'ids' => [1]])->assertForbidden();
        DB::table('agent_routes')->where('id', 2)->delete();
        $post('restart')->assertForbidden();
        DB::table('agents')->where('id', 1)->update(['dedicated_to' => 1]);
        $post('restart')->assertRedirect();
        $this->sync()->assertJsonPath('job.kind', 'restart');
    }

    public function test_signed_batch_completion_and_alert()
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v0.5.1', 'body' => '<!-- logivelle-sigstore-v2:ZGF0YQ==.c2ln -->'])]);
        $this->assertTrue(Fleet::check());
        $this->sync()->assertJsonPath('job', null);
        $this->post('/admin/agents/deploy', ['action' => 'deploy', 'ids' => [1, 2]])->assertRedirect();
        $this->assertDatabaseCount('agent_jobs', 2);
        $this->sync()->assertJsonPath('job.target', '0.5.1')->assertJsonPath('job.attestation', 'c2ln');
        $this->sync(['result' => ['id' => 1, 'state' => 'success'], 'version' => '0.5.1'])->assertOk();
        $this->assertDatabaseHas('agent_jobs', ['id' => 1, 'state' => 'success']);
        $this->get('/inbox')->assertOk()->assertSee('Agent1');
    }

    public function test_legacy_agents_and_legacy_packages_cannot_deploy(): void
    {
        $agent = DB::table('agents')->first();
        $old = ['version' => '0.5.1', 'bundle' => 'a', 'signature' => 'b'];
        $this->assertFalse(Fleet::queue($agent, $old, true));
        $agent->version = '0.3.2';
        $this->assertFalse(Fleet::queue($agent, $old + ['attestation' => 'proof'], true));
        $this->assertDatabaseCount('agent_jobs', 0);
    }

    public function test_policy_and_utc_window()
    {
        Instance::put('agent_release', ['version' => '0.5.1', 'bundle' => 'a', 'attestation' => 'b']);
        $url = '/admin/agents/deploy';
        $config = ['action' => 'configure', 'ids' => [1], 'policy' => 'scheduled', 'weekday' => now()->isoWeekday(), 'hour' => now()->hour];
        $this->post($url, $config + ['dedicated_to' => 1])->assertSessionHasErrors('dedicated_to');
        $this->post($url, ['hour' => (now()->hour + 1) % 24] + $config)->assertRedirect();
        $this->sync()->assertJsonPath('job', null);
        $this->post($url, $config)->assertRedirect();
        $this->sync()->assertJsonPath('job.target', '0.5.1');
        $this->sync(['result' => ['id' => 1, 'state' => 'rollback']])->assertOk();
        $this->post($url, ['policy' => 'automatic'] + $config)->assertRedirect();
        $this->sync()->assertJsonPath('job', null);
        Instance::put('agent_release', ['version' => '0.5.2', 'bundle' => 'a', 'attestation' => 'b']);
        $this->sync()->assertJsonPath('job.target', '0.5.2');
    }

    public function test_discovery_separates_ignored_sources_and_excludes_routes(): void
    {
        $this->sync(['sources'=>['local-syslog','unit:worker10.service','unit:worker2.service','source1']])->assertOk();
        $data = ['agent'=>1,'source'=>'local-syslog'];
        $this->post('/admin/agents', $data + ['action'=>'ignore'])->assertSessionHasNoErrors();
        $html = $this->get('/admin/agents')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-inventory="([^"]+)"/', $html, $matches));
        $rows = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['local-syslog','unit:worker2.service','unit:worker10.service'], array_column($rows,'source'));
        $this->assertSame(['syslog','journald','journald'], array_column($rows,'kind'));
        $this->assertSame([true,false,false], array_column($rows,'ignored'));
        $this->post('/admin/agents', $data + ['action'=>'restore'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('agents',['id'=>1,'ignored'=>'[]']);
    }

    public function test_discovered_source_can_create_a_stream_only_by_admin(): void
    {
        $source = 'compose:shop/web/1';
        $this->sync(['sources' => [$source], 'catalog' => [['source' => $source, 'kind' => 'docker', 'name' => 'shop-web', 'image' => 'web:1', 'project' => 'shop', 'state' => 'running']]])->assertOk();
        $this->get('/admin/agents')->assertOk()->assertSee('shop-web');
        $rule = ['action' => 'route', 'source' => $source, 'agent' => 1, 'stream_id' => 'new', 'project' => 1, 'stream_name' => 'web', 'preset' => 'laravel', 'channel' => 'stderr', 'history' => 3600];
        $this->post('/admin/agents', $rule)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('streams', ['name' => 'web', 'preset' => 'laravel', 'agents_only' => true]);
        $this->assertDatabaseHas('agent_routes', ['source' => $source, 'channel' => 'stderr', 'history' => 3600]);
        $this->post('/admin/agents', $rule)->assertSessionHasErrors('source');
        $member = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $member->id, 'role' => 'admin']);
        $this->actingAs($member)->post('/admin/agents', $rule)->assertForbidden();
        $this->get('/admin/agents')->assertForbidden();
        $this->post('/1/agents', ['agent' => 1, 'action' => 'move', 'route' => 1, 'stream' => 1])->assertForbidden();
    }

    public function test_diagnostics_are_acked_scoped_and_deduplicated(): void
    {
        $event = ['uid' => str_repeat('a', 32), 'route' => 1, 'at' => time(), 'kind' => 'file', 'code' => 'denied', 'count' => 0];
        $events = [$event, ['uid' => str_repeat('b', 32), 'route' => 2, 'code' => 'missing'] + $event];
        $diagnostics = compact('events') + ['eta' => 60, 'oldest' => time(), 'lost' => 4, 'total' => 8];
        foreach ([1, 2] as $i) {
            $this->sync(compact('diagnostics'))->assertOk()->assertJsonPath('diagnostic_receipt', str_repeat('b', 32));
        }
        $this->assertCount(2, json_decode(DB::table('agents')->find(1)->diagnostics)->events);
        $this->assertCount(1, json_decode(DB::table('agent_routes')->find(1)->diagnostics)->events);
        $this->get('/admin/agents')->assertOk()->assertSee('namei -l')->assertSee('1 min');
        $this->post('/admin/agents', ['agent' => 1, 'route' => 1, 'action' => 'diagnose'])->assertRedirect();
        $this->assertDatabaseHas('agent_routes', ['id' => 1, 'probe' => 1]);
        $this->post('/admin/agents', ['agent' => 2, 'route' => 1, 'action' => 'diagnose'])->assertNotFound();
        $this->sync(['diagnostics' => ['events' => [['code' => 'secret'] + $event]] + $diagnostics])->assertUnprocessable();
        $member = User::factory()->create();
        DB::table('members')->insert(['user_id' => $member->id, 'project_id' => 1, 'role' => 'developer']);
        $this->actingAs($member)->get('/1/agents')->assertOk()->assertSee('namei -l')->assertDontSee('source2')->assertDontSee('1 min');
        $this->get('/2/agents')->assertForbidden();
        DB::table('members')->update(['role' => 'reader']);
        $this->get('/1/agents')->assertOk()->assertDontSee('namei -l');
    }

    public function test_diagnostic_thresholds_recovery_and_subscription_scope(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $admin = auth()->id();
        $user = User::factory()->create();
        DB::table('members')->insert(['user_id' => $user->id, 'project_id' => 1, 'role' => 'developer']);
        foreach ([$admin, $user->id] as $uid) {
            DB::table('subscriptions')->insert(['project_id' => 1, 'user_id' => $uid, 'monitor_alerts' => true, 'critical' => false, 'channel' => 'telegram', 'settings' => encrypt(['password' => 'fake', 'chat' => '123'])]);
        }
        $report = ['revision' => 0, 'values' => AgentSettings::DEFAULTS, 'standby' => [], 'ceiling' => 100, 'used' => 75];
        $health = [['id' => 1, 'status' => 'denied', 'queued' => 0, 'probe' => 0]];
        $this->sync(['runtime_settings' => $report, 'health' => $health])->assertOk();
        CollectorDiagnostics::check();
        CollectorDiagnostics::check();
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->sync(['runtime_settings' => ['used' => 90] + $report, 'health' => $health])->assertOk();
        CollectorDiagnostics::check();
        Http::assertSentCount(4);
        $health[0]['status'] = 'running';
        $this->sync(['runtime_settings' => ['used' => 0] + $report, 'health' => $health])->assertOk();
        CollectorDiagnostics::check();
        Http::assertSentCount(7);
        $this->travel(6)->minutes();
        CollectorDiagnostics::check();
        Http::assertSentCount(8);
    }

    public function test_agent_loss_and_backlog_only_alert_admins_once(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok'=>true])]);
        $other = User::factory()->create(['admin'=>false]);
        DB::table('members')->insert(['user_id'=>$other->id, 'project_id'=>1, 'role'=>'admin']);
        foreach ([auth()->id(), $other->id] as $uid) {
            DB::table('subscriptions')->insert(['project_id'=>1, 'user_id'=>$uid, 'monitor_alerts'=>true, 'critical'=>false, 'channel'=>'telegram', 'settings'=>encrypt(['password'=>'fake','chat'=>'123'])]);
        }
        $this->sync(['dropped'=>4, 'queued'=>3, 'diagnostics'=>['oldest'=>now()->subMinutes(6)->timestamp,'events'=>[], 'lost'=>4,'total'=>4]])->assertOk();
        CollectorDiagnostics::check();
        CollectorDiagnostics::check();
        Http::assertSentCount(2);
        $this->sync(['dropped'=>4, 'queued'=>0])->assertOk();
        CollectorDiagnostics::check();
        Http::assertSentCount(3);
    }

    public function test_file_patterns_require_admin_and_local_grants(): void
    {
        $base = AgentSettings::DEFAULTS;
        $report = ['revision' => 0, 'values' => $base, 'standby' => ['file'], 'central' => true, 'ceiling' => 100, 'used' => 0];
        $sync = fn () => $this->sync(['runtime_settings' => $report, 'discovery' => ['roots' => ['/var/log'], 'docker' => 'socket', 'checks' => []]])->assertOk();
        $sync();
        $this->get('/admin/agents')->assertOk()->assertSee('file_patterns')->assertSee('DOCKER_HOST');
        $path = '/admin/agents/1/settings';
        $edit = ['operation' => 'save', 'revision' => 0, 'inventories' => ['file']] + $base;
        $this->post($path, ['file_patterns' => '/var/log/../x.log'] + $edit)->assertSessionHasErrors('paths.0');
        $this->post($path, ['file_patterns' => '/var/logs/x.log'] + $edit)->assertSessionHasErrors('file_patterns');
        $this->post($path, ['file_patterns' => "/var/log/*.log\n/var/log/nginx/access.log"] + $edit)->assertRedirect();
        $sync()->assertJsonPath('runtime_settings.values.paths.1', '/var/log/nginx/access.log');
        $this->actingAs(User::factory()->create(['admin' => false]))->post($path, $edit)->assertForbidden();
    }

    public function test_admin_config_is_scoped_validated_and_acknowledged(): void
    {
        $path = '/admin/agents/1/settings';
        $base = AgentSettings::DEFAULTS;
        $report = ['revision' => 0, 'values' => $base, 'standby' => ['journald', 'syslog'], 'ceiling' => 104857600, 'used' => 0, 'rejected' => null];
        $sync = fn ($r) => $this->sync(['version' => '0.9.0', 'runtime_settings' => $r])->assertOk();
        $sync($report)->assertJsonPath('runtime_settings.revision', 0);
        $this->get('/admin/agents')->assertOk()->assertSee('name="buffer_percent"', false);
        $values = ['interval' => 20, 'environment' => 'staging', 'inventories' => ['journald'], 'disabled' => ['file']] + $base;
        $edit = ['operation' => 'save', 'revision' => 0] + $values;
        $this->post($path, ['interval' => 99] + $edit)->assertSessionHasErrors('interval');
        $this->post($path, ['inventories' => ['docker']] + $edit)->assertStatus(422);
        $this->post($path, $edit)->assertRedirect();
        $this->post($path, $edit)->assertSessionHasErrors('revision');
        $sync($report)->assertJsonPath('runtime_settings.revision', 1)->assertJsonPath('runtime_settings.values.environment', 'staging');
        $agent = fn () => DB::table('agents')->find(1);
        $this->assertSame('Pending', AgentSettings::status($agent()));
        $sync(['rejected' => 1] + $report);
        $this->assertSame('Rejected', AgentSettings::status($agent()));
        $sync(['revision' => 1, 'values' => $values] + $report);
        $this->assertSame('Applied', AgentSettings::status($agent()));
        $this->post($path, ['operation' => 'rollback', 'revision' => 1])->assertRedirect();
        $sync($report)->assertJsonPath('runtime_settings.revision', 2)->assertJsonPath('runtime_settings.values.interval', 15);
        $this->get('/admin/agents')->assertOk()->assertSee('v0.15.0')->assertSee('DOCKER_GID')->assertSee('SupplementaryGroups=docker')->assertSee('sudo systemctl daemon-reload')->assertSee('install.sh --prepare')->assertSee('name="target"', false);
        $this->post($path, ['operation' => 'restore', 'revision' => 2, 'target' => 1])->assertRedirect();
        $this->assertSame(3, AgentSettings::current($agent())['revision']);
        $this->assertSame('staging', AgentSettings::current($agent())['values']['environment']);
        $this->post($path, ['revision' => 3] + $edit)->assertRedirect();
        $this->assertSame(3, AgentSettings::current($agent())['revision']);
        $this->post($path, ['operation' => 'restore', 'revision' => 3, 'target' => 99])->assertStatus(409);
        $this->assertNull(DB::table('agents')->find(2)->desired_config);
        $member = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $member->id, 'role' => 'admin']);
        $this->actingAs($member)->post($path, ['operation' => 'reset', 'revision' => 2])->assertForbidden();
        $this->get('/1/agents')->assertDontSee('staging')->assertDontSee('buffer_percent');
    }
}
