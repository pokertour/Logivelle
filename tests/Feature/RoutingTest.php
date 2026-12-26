<?php

namespace Tests\Feature;

use App\Livewire\Routing;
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
}
