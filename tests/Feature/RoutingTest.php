<?php

namespace Tests\Feature;

use App\Archive;
use App\Livewire\LogContext;
use App\Livewire\Routing;
use App\LogReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RoutingTest extends TestCase
{
    use RefreshDatabase;

    private $user;

    private function rule($field, $op, $value, $target, $copy = false): array
    {
        return compact('target', 'copy') + ['mode' => 'all', 'conditions' => [compact('field', 'op', 'value')]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs($this->user = User::factory()->create());
        DB::table('projects')->insert([['id' => 1, 'name' => 'App'], ['id' => 2, 'name' => 'Other']]);
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $this->user->id, 'role' => 'admin']);
        foreach (['Docker', 'Schedule', 'Errors', 'General', 'Private'] as $i => $name) {
            DB::table('streams')->insert(['id' => $i + 1, 'project_id' => $i === 4 ? 2 : 1, 'name' => $name, 'digest' => hash('sha256', $name), 'preset' => 'json']);
        }
    }

    public function test_agent_batch_first_match_copy_and_replay(): void
    {
        $rules = [$this->rule('context.channel', 'is', 'schedule', 2), $this->rule('level', 'min', 'error', 3), $this->rule('level', 'is', 'info', 4, true)];
        $ui = Livewire::test(Routing::class, ['project' => 1])->assertDontSee('Private')->set('rules', $rules)
            ->set('sample', '{"level":"error","message":"run","channel":"schedule"}')->assertSee('#1 → Schedule')
            ->call('save')->assertHasNoErrors();
        DB::table('agents')->insert(['name' => 'demo', 'digest' => hash('sha256', 'agent')]);
        DB::table('agent_routes')->insert(['agent_id' => 1, 'stream_id' => 1, 'source' => 'docker:demo']);
        $data = ['delivery_id' => str_repeat('a', 32), 'logs' => ['{"level":"error","message":"job","channel":"schedule"}', '{"level":"critical","message":"crash"}', '{"level":"info","message":"ready"}', '{"level":"debug","message":"other"}']];
        for ($i = 0; $i < 2; $i++) {
            $this->withToken('agent')->postJson('/api/v1/agents/1/logs/batch', $data)->assertCreated()->assertJsonPath('accepted', 4);
        }
        $rows = DB::table('events')->join('issues', 'issues.id', 'events.issue_id')->orderBy('events.id');
        $this->assertEquals([1, 1, 2, 3, 4], $rows->pluck('stream_id')->all());
        $this->assertEquals(strlen(json_encode($data)), DB::table('events')->sum('wire_bytes'));
        $this->assertEquals([1, 1, 1, 'fallback' => 1], json_decode(DB::table('routing_versions')->value('hits'), true));
        $ui->call('move', 1, 0)->call('save')->assertSet('version', 2)->call('loadVersion', 1)->assertSet('rules.0.target', 2);
    }

    public function test_destinations_and_admin_permissions_are_rechecked(): void
    {
        $this->get('/2/routing')->assertForbidden();
        $ui = Livewire::test(Routing::class, ['project' => 1]);
        $ui->set('rules', [$this->rule('message', 'contains', 'x', 5)])->call('save')->assertHasErrors('rules.0.target');
        $ui->set('rules', [$this->rule('message', 'regex', '[', 3)])->call('save')->assertHasErrors('rules');
        $ui->set('rules', [$this->rule('tags.channel', 'regex', '^job', 3)])->call('save')->assertHasNoErrors();
        $event = ['level' => 'info', 'message' => 'x', 'tags' => ['channel' => 'jobs']];
        $this->withToken('Docker')->postJson('/api/v1/events', $event)->assertCreated();
        $this->assertDatabaseHas('issues', ['stream_id' => 3]);
        DB::table('streams')->where('id', 3)->update(['ingest_mode' => 'strict']);
        $this->withToken('Docker')->postJson('/api/v1/events', $event)->assertCreated();
        $this->assertDatabaseHas('issues', ['stream_id' => 1]);
        DB::table('members')->update(['role' => 'developer']);
        $ui->call('save')->assertForbidden();
    }

    public function test_combined_conditions_and_stale_editor(): void
    {
        $stale = Livewire::test(Routing::class, ['project' => 1]);
        $rule = $this->rule('channel', 'is', 'schedule', 2);
        $rule['conditions'][] = ['field' => 'message', 'op' => 'contains', 'value' => 'backup'];
        $ui = Livewire::test(Routing::class, ['project' => 1])->set('rules', [$rule])->call('save')->assertHasNoErrors();
        $stale->call('save')->assertHasErrors('rules');
        $data = ['level' => 'info', 'message' => 'backup'];
        $this->withToken('Docker')->postJson('/api/v1/events', $data)->assertCreated();
        $this->assertDatabaseMissing('issues', ['stream_id' => 2]);
        $ui->set('rules.0.mode', 'any')->call('save')->assertHasNoErrors();
        $this->withToken('Docker')->postJson('/api/v1/events', $data)->assertCreated();
        $this->assertDatabaseHas('issues', ['stream_id' => 2]);
        $ui->call('remove', 0)->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('routing_versions', 3);
    }

    public function test_destination_masks_and_no_recursive_routing(): void
    {
        DB::table('privacy_settings')->insert(['scope' => 'stream:2', 'settings' => json_encode(['rules' => 'Enabled', 'paths' => 'context.personal'])]);
        $ui = Livewire::test(Routing::class, ['project' => 1]);
        $ui->set('rules', [$this->rule('level', 'is', 'info', 2)])->call('save')->assertHasNoErrors();
        $ui->call('select', 2)->set('rules', [$this->rule('level', 'is', 'info', 3)])->call('save')->assertHasNoErrors();
        $this->withToken('Docker')->postJson('/api/v1/events', ['level' => 'info', 'message' => 'job', 'context' => ['personal' => 'private-data']])->assertCreated();
        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseHas('issues', ['stream_id' => 2]);
        $this->assertStringNotContainsString('private-data', DB::table('events')->value('payload'));
    }

    public function test_filter_policy_and_suggestions(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("select setval(pg_get_serial_sequence('streams','id'),5)");
        }
        $ui = Livewire::test(Routing::class, ['project' => 1])->set('policy.health', true)->set('policy.icon', true)->set('policy.debug', true)->set('policy.percent', 0)->call('save')->assertHasNoErrors();
        $logs = ['{"message":"GET /health","level":"info"}', '{"message":"GET /health","level":"error"}', '{"message":"ping","level":"debug"}', '{"message":"ok","status":200}', '{"message":"GET /favicon.ico","status":503}', '{"message":"cron job"}'];
        $this->withToken('Docker')->postJson('/api/v1/logs/batch', compact('logs'))->assertCreated()->assertJsonPath('accepted', 3)->assertJsonPath('excluded', 3);
        $stats = json_decode(DB::table('routing_versions')->value('hits'), true);
        $this->assertSame(3, $stats['ignored']);
        $this->assertGreaterThan(0, $stats['bytes']);
        Archive::compact();
        $ui->call('analyze')->assertSet('analysis.Scheduler', 1)->assertSet('analysis.Errors', 1)->call('suggest')->assertCount('rules', 3);
        $this->assertDatabaseCount('routing_versions', 1);
    }

    public function test_replay_archives_in_place_without_alerts(): void
    {
        DB::table('streams')->where('id', 1)->update(['preset' => 'text']);
        $this->withToken('Docker')->postJson('/api/v1/logs/batch', ['logs' => ['{"message":"failure","level":"error"}']])->assertCreated();
        $this->withToken('Docker')->postJson('/api/v1/events', ['message' => 'native', 'level' => 'info'])->assertCreated();
        Archive::compact();
        $this->assertDatabaseMissing('events', ['block_id' => null]);
        DB::table('streams')->where('id', 1)->update(['preset' => 'json']);
        $ui = Livewire::test(Routing::class, ['project' => 1])->set('rules', [$this->rule('level', 'min', 'error', 3)])->call('save')->set('mode', 'both')->call('simulate')->assertHasNoErrors();
        $this->assertDatabaseMissing('events', ['message' => 'failure']);
        $ui->call('queueReplay')->assertHasNoErrors();
        LogReview::tick();
        LogReview::tick();
        $this->assertDatabaseHas('log_replays', ['state' => 'done', 'processed' => 1]);
        $this->assertDatabaseHas('events', ['message' => 'failure', 'level' => 'error']);
        $this->assertDatabaseHas('issues', ['stream_id' => 3, 'status' => 'resolved']);
        $this->assertDatabaseCount('events', 2);
        $this->assertDatabaseCount('incident_history', 0);
    }

    public function test_context_stays_inside_authorized_application(): void
    {
        foreach (['a', 'b', 'c'] as $msg) {
            $this->withToken('Docker')->postJson('/api/v1/events', ['message' => 'line-'.$msg, 'level' => 'info'])->assertCreated();
        }
        $this->withToken('Schedule')->postJson('/api/v1/events', ['message' => 'second-stream', 'level' => 'info'])->assertCreated();
        $this->withToken('Private')->postJson('/api/v1/events', ['message' => 'foreign-message', 'level' => 'info'])->assertCreated();
        $id = DB::table('events')->where('message', 'line-b')->value('id');
        $ui = Livewire::test(LogContext::class, ['project' => 1, 'event' => $id])->set('expanded', true)
            ->assertSee('line-a')->assertSee('line-c')->assertDontSee('second-stream')->set('all', true)->assertSee('second-stream')->assertDontSee('foreign-message');
        DB::table('members')->delete();
        $ui->set('size', 10)->assertForbidden();
    }

    public function test_agent_exclusions_are_counted_once_and_errors_survive(): void
    {
        Livewire::test(Routing::class, ['project' => 1])->set('policy.pattern', '^ping')->call('save')->assertHasNoErrors();
        $agent = DB::table('agents')->insertGetId(['name' => 'demo', 'digest' => hash('sha256', 'testkey')]);
        $route = DB::table('agent_routes')->insertGetId(['agent_id' => $agent, 'stream_id' => 1, 'source' => 'demo']);
        $data = ['delivery_id' => str_repeat('c', 32), 'logs' => ['{"message":"ping","level":"info"}', '{"message":"ping","level":"critical"}']];
        for ($n = 0; $n < 2; $n++) {
            $this->withToken('testkey')->postJson("/api/v1/agents/$route/logs/batch", $data)->assertCreated()->assertJsonPath('accepted', 1)->assertJsonPath('excluded', 1);
        }
        $this->assertDatabaseCount('events', 1);
        $this->assertSame(1, json_decode(DB::table('routing_versions')->value('hits'), true)['ignored']);
    }

    public function test_membership_revocation_cancels_pending_replay(): void
    {
        $ui = Livewire::test(Routing::class, ['project' => 1])->set('rules', [$this->rule('level', 'is', 'info', 3)])->call('save');
        $this->withToken('Schedule')->postJson('/api/v1/events', ['message' => 'before', 'level' => 'info'])->assertCreated();
        $ui->call('select', 2)->set('rules', [$this->rule('level', 'is', 'info', 3)])->call('save')->set('mode', 'route')->call('simulate')->call('queueReplay')->assertHasNoErrors();
        DB::table('members')->delete();
        LogReview::tick();
        $this->assertDatabaseHas('log_replays',['state' => 'failed', 'processed' => 0]);
        $this->assertDatabaseMissing('issues',['stream_id' => 3]);
    }
}
