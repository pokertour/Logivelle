<?php

namespace Tests\Feature;

use App\Incidents;
use App\Livewire\Console;
use App\Models\User;
use App\Tickets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class IncidentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]))->withSession(['auth.password_confirmed_at' => time()]);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'API', 'digest' => hash('sha256', 'demo')]);
    }

    private function event($level = 'error', $release = '1.0')
    {
        $this->withToken('demo')->postJson('/api/v1/events', compact('level', 'release') + ['message' => 'Private '.$level, 'context' => ['customer' => 'Alice']])->assertCreated();
    }

    private function console()
    {
        return Livewire::test(Console::class, ['project' => 1]);
    }

    public function test_dashboard_filter_draft_is_atomic_and_scoped(): void
    {
        $this->event();
        $this->event('info');
        $this->console()->call('applyDashboardFilters', ['level'=>'error', 'project'=>'99'])
            ->assertSet('project', 1)->assertSee('Private error')->assertDontSee('Private info')
            ->call('applyDashboardFilters', ['field'=>'context._raw', 'value'=>'secret'])
            ->assertSet('level', 'error')->assertSet('search', '')
            ->call('applyDashboardFilters', ['country'=>'fr', 'asn'=>'AS16276'])
            ->assertSet('search', 'geo.country_code="FR" geo.asn:"AS16276"')
            ->call('clearFilters')->assertSee('Private info');
    }

    public function test_switching_application_clears_only_incompatible_streams(): void
    {
        DB::table('projects')->insert(['id' => 2, 'name' => 'Warehouse']);
        Livewire::test(Console::class)->set('source', '1')
            ->set('appFilter', '1')->assertSet('source', '1')
            ->set('appFilter', '2')->assertSet('source', '')
            ->assertDontSee('<option value="1">Shop / API</option>', false)
            ->set('appFilter', '')->assertSee('<option value="1">Shop / API</option>', false);
    }

    public function test_threshold_and_access()
    {
        $this->event('info');
        $this->event();
        $this->console()->assertSee('Private info')->set('mode', 'issues')->assertDontSee('Private info')->assertSee('Private error')
            ->set('detail', 1)->assertDontSee('Résoudre');
        $this->console()->call('change', 1, 'resolved')->assertNotFound();
        $this->console()->set('incidentRank', 1)->call('settings')->set('mode', 'issues')->assertSee('Private info');
        $user = User::factory()->create();
        $this->console()->call('assign', 2, $user->id)->assertForbidden();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'developer']);
        $this->console()->call('assign', 2, $user->id)->set('note', 'Checking')->call('comment', 2)->call('change', 2, 'working');
        $this->get('/1?incident=2')->assertOk()->assertSee('Checking')->assertSee('En cours');
        $this->assertDatabaseHas('issues', ['id' => 2, 'assignee' => $user->id]);
        DB::table('members')->update(['role' => 'reader']);
        $this->actingAs($user)->get('/admin/tickets')->assertForbidden();
        $this->console()->call('ticket', 2, 'github', 'no-access')->assertForbidden();
    }

    public function test_release_resolution_and_regression()
    {
        $this->event();
        $this->console()->call('change', 1, 'waiting');
        foreach ([['1.0', 'production'], ['2.0', 'staging']] as [$version,$env]) {
            $this->withToken('demo')->postJson('/api/v1/deployments', ['release' => $version, 'environment' => $env])->assertCreated();
            $this->assertDatabaseHas('issues', ['status' => 'waiting']);
        }
        $this->withToken('demo')->postJson('/api/v1/deployments', ['release' => '2.0', 'environment' => 'production'])->assertCreated();
        $this->assertDatabaseHas('issues', ['status' => 'resolved']);
        $this->event('error', '2.0');
        $this->assertDatabaseHas('issues', ['status' => 'open', 'regression' => true]);
        $this->assertDatabaseHas('incident_history', ['action' => 'regression']);
    }

    public function test_temporary_mute_and_auto_resolution()
    {
        $this->event();
        $this->console()->call('change', 1, 'ignored', 24)->set('resolveDays', 2)->call('settings');
        $this->travel(3)->hours();
        $this->event();
        Incidents::maintain();
        $this->assertDatabaseHas('issues', ['status' => 'ignored']);
        $this->travel(22)->hours();
        Incidents::maintain();
        $this->assertDatabaseHas('issues', ['status' => 'open']);
        $this->travel(3)->days();
        Incidents::maintain();
        $this->assertDatabaseHas('issues', ['status' => 'resolved']);
        $this->assertDatabaseHas('incident_history', ['action' => 'automatic']);
        $this->assertDatabaseCount('events', 2);
    }

    public function test_all_connectors_with_mock_responses()
    {
        $this->event();
        $base = 'https://tools.example.org';
        config(['tickets.endpoints' => [$base]]);
        Http::fake([
            "$base/repos/team/app/issues" => Http::response(['number' => 15, 'html_url' => "$base/team/app/issues/15"], 201),
            "$base/api/v4/projects/123/issues" => Http::response(['iid' => 23, 'web_url' => "$base/team/app/issues/23"], 201),
            "$base/apirest.php/initSession" => Http::response(['session_token' => 'session']),
            "$base/apirest.php/Ticket" => Http::response(['id' => 4], 201),
            "$base/apirest.php/killSession" => Http::response([]),
            "$base/webservices/rest.php*" => Http::response(['code' => 0, 'objects' => ['Incident::7' => ['code' => 0, 'key' => '7', 'fields' => ['ref' => 'I-007']]]]),
            $base => Http::response(['id' => 'T-8'], 201),
        ]);
        $this->get('/admin/tickets')->assertOk();
        foreach (['github' => '15', 'gitlab' => '23', 'glpi' => '4', 'itop' => 'I-007', 'webhook' => 'T-8'] as $driver => $reference) {
            $this->post('/admin/tickets', compact('base', 'driver') + ['project_id' => 1, 'token' => 'secret-token', 'target' => $driver === 'gitlab' ? '123' : 'team/app', 'app_token' => 'application', 'org_id' => 1, 'caller_id' => 2])->assertSessionHasNoErrors();
            $this->console()->set('detail', 1)->call('ticket', 1, $driver, Tickets::destinations(1)[$driver]['revision'])->assertHasNoErrors()->assertDontSee('secret-token')
                ->call('ticket', 1, $driver, Tickets::destinations(1)[$driver]['revision'])->assertHasErrors('ticket');
            $this->assertDatabaseHas('incident_tickets', compact('driver', 'reference') + ['state' => 'created']);
        }
        Http::assertSentCount(7);
        Http::assertNotSent(fn ($request) => str_contains($request->body(), 'Private error') || str_contains($request->body(), 'Alice'));
        $this->assertStringNotContainsString('secret-token', DB::table('ticket_connectors')->value('settings'));
    }

    public function test_changed_destination_requires_fresh_confirmation()
    {
        $this->event();
        $config = ['driver' => 'github', 'base' => 'https://api.github.com', 'project_id' => 1, 'token' => 'secret', 'target' => 'team/app'];
        $this->post('/admin/tickets', $config)->assertSessionHasNoErrors();
        $revision = Tickets::destinations(1)['github']['revision'];
        $config['target'] = 'team/other';
        $this->post('/admin/tickets', $config)->assertSessionHasNoErrors();
        $this->console()->call('ticket', 1, 'github', $revision)->assertStatus(409);
        $this->assertDatabaseCount('incident_tickets', 0);
    }

    public function test_uncertain_ticket_is_not_resent()
    {
        $this->event();
        Http::fake(['*' => Http::response([], 503)]);
        $this->post('/admin/tickets', ['driver' => 'github', 'base' => 'https://api.github.com', 'project_id' => 1, 'token' => 'secret', 'target' => 'team/app'])->assertSessionHasNoErrors();
        $this->console()->call('ticket', 1, 'github', Tickets::destinations(1)['github']['revision'])->assertHasErrors('ticket')->call('ticket',1,'github',Tickets::destinations(1)['github']['revision']);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('incident_tickets',['state' => 'uncertain']);
    }

    public function test_bulk_resolution_is_scoped_and_crosses_pages(): void
    {
        DB::table('projects')->insert(['id'=>2,'name'=>'Other']);
        DB::table('streams')->insert(['id'=>2,'project_id'=>2,'name'=>'Other','digest'=>hash('sha256','other')]);
        foreach (range(1,207) as $id) {
            DB::table('issues')->insert(['id'=>$id,'stream_id'=>$id===207?2:1,'fingerprint'=>hash('sha256',(string)$id),
                'severity'=>$id===206?1:4,'environment'=>'prod','status'=>match ($id) {
                    1=>'working',2=>'waiting',204=>'ignored',205=>'resolved',default=>'open',
                }]);
            DB::table('events')->insert(['issue_id'=>$id,'received'=>now(),'environment'=>'prod','message'=>'Example '.$id,'level'=>'error','payload'=>'{}']);
        }
        $ui = $this->console()->set('mode','issues')->set('status','working')->call('previewResolution')
            ->assertSet('resolution.filtered.count',1)->assertSet('resolution.all.count',203)
            ->call('resolveMany','filtered')->assertDispatched('toast');
        $this->assertDatabaseHas('issues',['id'=>1,'status'=>'resolved']);
        $this->assertDatabaseHas('issues',['id'=>2,'status'=>'waiting']);
        $ui->call('previewResolution')->call('resolveMany','all')->assertSet('resolution',null);
        $this->assertDatabaseHas('issues',['id'=>204,'status'=>'ignored']);
        $this->assertDatabaseHas('issues',['id'=>206,'status'=>'open']);
        $this->assertDatabaseHas('issues',['id'=>207,'status'=>'open']);
        $this->assertSame(203, DB::table('incident_history')->where('action','resolved')->where('user_id',auth()->id())->count());
        $this->assertDatabaseCount('events',207);
    }

    public function test_bulk_resolution_requires_current_review_and_write_access(): void
    {
        $this->event();
        $user = User::factory()->create();
        DB::table('members')->insert(['project_id'=>1,'user_id'=>$user->id,'role'=>'developer']);
        $this->actingAs($user);
        $ui=$this->console()->set('mode','issues')->call('previewResolution');
        DB::table('issues')->update(['status'=>'working']);
        $ui->call('resolveMany','all')->assertSet('resolution',null)->call('previewResolution');
        $this->assertDatabaseHas('issues',['status'=>'working']);
        DB::table('members')->update(['role'=>'reader']);
        $ui->call('resolveMany','all')->assertForbidden();
        $this->console()->set('mode','issues')->assertDontSee(__('Resolve all'))->call('previewResolution')->assertForbidden();
        $this->assertDatabaseHas('issues',['status'=>'working']);
    }
}
