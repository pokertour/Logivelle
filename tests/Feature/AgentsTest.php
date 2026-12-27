<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_routes_are_individually_scoped_and_revocable()
    {
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]))->withSession(['auth.password_confirmed_at' => time()]);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
        DB::table('streams')->insert(['id' => 1, 'name' => 'API', 'project_id' => 1]);
        $this->post('/admin/agents', ['action' => 'create', 'name' => 'node'])->assertRedirect();
        DB::table('agents')->update(['enroll_until'=>null]); // Legacy bearer fixture
        $key = decrypt(session('agent_key'));
        $route = ['agent' => 1, 'source' => 'Shop/api', 'stream_id' => 1, 'action' => 'route'];
        $this->post('/admin/agents', $route)->assertRedirect();
        $this->get('/admin/agents')->assertOk()->assertSee('Shop/api');
        $this->withToken($key)->postJson('/api/v1/agents/sync', ['version' => '0.2.0', 'sources' => ['Shop/api'], 'queued' => 1, 'dropped' => 0])->assertOk()->assertJsonPath('routes.0.id', 1);
        $page = \Livewire\Livewire::test(\App\Livewire\Console::class, ['project'=>1])
            ->assertDontSee('setup-guide')->assertSee('/1/agents');
        $payload = ['delivery_id' => str_repeat('a', 32), 'logs' => ['Hello'], 'environment' => 'test', 'origin' => 'demo'];
        $url = '/api/v1/agents/1/logs/batch';
        $this->withToken($key)->postJson($url, $payload)->assertCreated();
        $this->withToken($key)->postJson($url, $payload)->assertCreated()->assertJsonPath('accepted', 1);
        $this->withToken($key)->postJson($url, array_replace($payload, ['logs' => ['different']]))->assertConflict();
        $this->assertDatabaseCount('delivery_receipts', 1);
        $page->call('$refresh')->assertDontSee('setup-guide')->assertSee('Hello');
        $this->assertDatabaseHas('events', ['environment' => 'test', 'message' => 'Hello']);
        $this->withToken($key)->postJson('/api/v1/logs/batch', $payload)->assertUnauthorized();
        $this->post('/admin/agents', ['action' => 'create', 'name' => 'other']);
        DB::table('agents')->update(['enroll_until'=>null]); // Legacy bearer fixture
        $this->withToken(decrypt(session('agent_key')))->postJson($url, $payload)->assertForbidden();
        $this->post('/admin/agents', ['action' => 'pause', 'agent' => 1, 'route' => 1])->assertRedirect();
        $this->withToken($key)->postJson($url, $payload)->assertForbidden();
        $this->post('/admin/agents', ['action' => 'revoke', 'agent' => 1, 'confirmation' => 'node'])->assertRedirect();
        $this->withToken($key)->postJson($url, $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->get('/admin/agents')->assertForbidden();
        $this->assertDatabaseCount('events',1);
    }

    public function test_source_preview_is_bounded_and_admin_only(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['admin'=>true]));
        $this->post('/admin/agents',['action'=>'create','name'=>'preview-host'])->assertRedirect();
        DB::table('agents')->update(['enroll_until'=>null]);
        $token=decrypt(session('agent_key'));
        $sync='/api/v1/agents/sync';
        $data=['version'=>'0.16.1','queued'=>0,'dropped'=>0,'sources'=>['docker:web'],'catalog'=>[['source'=>'docker:web','name'=>'web','kind'=>'docker','image'=>'nginx:stable']]];
        $this->withToken($token)->postJson($sync,$data)->assertOk();
        $url='/admin/agents/1/preview';
        $this->postJson($url,['source'=>'file:/etc/passwd'])->assertConflict();
        $ticket=$this->postJson($url,['source'=>'docker:web'])->assertOk()->json('ticket');
        $this->withToken($token)->postJson($sync,$data)->assertJsonPath('preview.id',$ticket);
        $data['preview']=['id'=>$ticket,'duplicate'=>true,'status'=>'ok','lines'=>[['format'=>'nginx','level'=>'info','bytes'=>75,'text'=>'no raw samples']]];
        $this->withToken($token)->postJson($sync,$data)->assertUnprocessable();
        unset($data['preview']['lines'][0]['text']);
        $this->withToken($token)->postJson($sync,$data)->assertOk();
        $this->postJson($url,compact('ticket'))->assertJsonPath('lines.0.bytes',75);
        $this->assertDatabaseCount('agent_routes',0);
        $this->actingAs(User::factory()->create(['admin'=>false]))->postJson($url,compact('ticket'))->assertForbidden();
    }
}
