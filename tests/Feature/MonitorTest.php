<?php

namespace Tests\Feature;

use App\Livewire\Console;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('fr');
        $this->withoutVite();
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project'.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'api', 'digest' => hash('sha256', 'key'.$i)]);
        }
    }

    public function test_guide_waits_for_a_log_from_this_application_and_protects_existing_keys(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));
        DB::table('projects')->insert(['id' => 3, 'name' => 'New service']);
        $guide = Livewire::test(Console::class, ['project' => 3])
            ->call('openStream')->assertSee('api-production', false)->call('closeStream')
            ->set('stream', 'worker')->call('addStream');
        $id = DB::table('streams')->where('project_id', 3)->value('id');
        $guide->call('rotate', $id, false, true)->assertDispatched('key-created');
        $digest = DB::table('streams')->find($id)->digest;
        $guide->call('rotate', $id, false, true)->assertNotDispatched('key-created');
        $this->assertSame($digest, DB::table('streams')->find($id)->digest);
        $this->withToken('key1')->postJson('/api/v1/events', ['level' => 'info', 'message' => 'Other service'])->assertCreated();
        $guide->call('$refresh')->assertSee('LOGIVELLE_KEY');
        DB::table('streams')->where('id', $id)->update(['digest' => hash('sha256', 'worker-key')]);
        $this->withToken('worker-key')->postJson('/api/v1/events', ['level' => 'info', 'message' => 'Ready'])->assertCreated();
        $guide->call('$refresh')->assertSee('?detail=')->assertDontSee('LOGIVELLE_KEY');
        Livewire::test(Console::class, ['project' => 3])->assertDontSee('setup-guide');
    }

    public function test_integration_receipts_are_scoped_to_the_stream(): void
    {
        $user = User::factory()->create();
        DB::table('members')->insert(['user_id' => $user->id, 'project_id' => 1, 'role' => 'developer']);
        $this->actingAs($user)->get('/1/integrations/1')->assertOk()->assertSee('logivelle.mjs')->assertDontSee(hash('sha256', 'key1'));
        $this->get('/2/integrations/2')->assertForbidden();
        $this->get('/1/integrations/2')->assertNotFound();
        $event = ['message' => 'Logivelle connection test', 'level' => 'info'];
        $this->withToken('key2')->postJson('/api/v1/events', $event)->assertCreated();
        $this->get('/1/integrations/1')->assertSee('Aucun test reçu');
        $this->withToken('key1')->postJson('/api/v1/events', $event)->assertCreated();
        $this->get('/1/integrations/1')->assertSee(' UTC')->assertDontSee('Aucun test reçu');
    }

    private function sendEvent($id)
    {
        return $this->withToken('key'.$id)->postJson('/api/v1/events', ['message' => 'Crash'.$id, 'level' => 'error', 'context' => ['password' => 'hide-me']]);
    }

    public function test_auth_and_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $admin = User::factory()->create(['admin' => true]);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Project2');
        $this->get('/1/settings')->assertOk()->assertSee('Révoquer');
        Livewire::test(Console::class, ['project' => 1])->set('stream', 'worker')->call('addStream')->assertSee('worker')->call('rotate', 1)->assertDispatched('key-created');
        $this->sendEvent(1)->assertUnauthorized();
    }

    public function test_isolation_and_revocation(): void
    {
        $this->sendEvent(1)->assertCreated();
        $this->sendEvent(2)->assertCreated();
        $user = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'reader']);
        $this->actingAs($user)->get('/2')->assertForbidden();
        $this->get('/')->assertOk()->assertSee('Crash1')->assertDontSee('Crash2');
        Livewire::test(Console::class, ['project' => 1])->set('detail', 2)->assertDontSee('Crash2')->call('rotate', 1)->assertForbidden();
        Livewire::test(Console::class, ['project' => 1])->call('change', 1, 'ignored')->assertForbidden();
        DB::table('members')->update(['role' => 'admin']);
        $screen = Livewire::test(Console::class, ['project' => 1])->call('rotate', 2, true);
        Livewire::test(Console::class, ['project' => 1])->call('change', 2, 'resolved')->assertNotFound();
        $this->sendEvent(2)->assertCreated();
        $this->assertDatabaseHas('issues', ['id' => 2, 'status' => 'open']);
        DB::table('members')->delete();
        $screen->call('settings')->assertForbidden();
    }

    public function test_ingestion(): void
    {
        $this->postJson('/api/v1/events', [])->assertUnauthorized();
        $this->sendEvent(1)->assertCreated();
        $this->sendEvent(1)->assertCreated();
        $this->assertDatabaseCount('issues', 1);
        $this->assertDatabaseCount('events', 2);
        $this->assertStringNotContainsString('hide-me', DB::table('events')->value('payload'));
        $this->actingAs(User::factory()->create(['admin' => true]));
        Livewire::test(Console::class, ['project' => 1])->set('detail', 1)->assertSee('masqué')->call('change', 1, 'resolved')->assertSee('Résolu');
        $this->sendEvent(1)->assertCreated();
        $this->assertDatabaseHas('issues', ['status' => 'open']);
        $this->postJson('/api/v1/events/batch', ['events' => [['level' => 'warning', 'message' => 'ok'], ['level' => 'oops']]])->assertUnprocessable();
        $this->assertDatabaseCount('events', 3);
        $this->postJson('/api/v1/events/batch', ['events' => [['level' => 'warning', 'message' => 'ok']]])->assertCreated();
        $this->postJson('/api/v1/heartbeat')->assertNoContent();
        $this->travel(31)->days();
        $this->sendEvent(2)->assertCreated();
        $this->artisan('logivelle:prune')->assertSuccessful();
        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseCount('issues', 1);
    }

    public function test_limits_and_purge(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));
        $panel = Livewire::test(Console::class, ['project' => 1])->set('quota', 1)->set('alert', 'alerts@example.org')->call('settings')->assertHasNoErrors();
        $this->sendEvent(1)->assertCreated();
        $this->sendEvent(1)->assertStatus(429);
        $this->sendEvent(2)->assertCreated();
        $panel->call('purge');
        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseHas('events', ['message' => 'Crash2']);
    }

    public function test_members(): void
    {
        $this->actingAs(User::factory()->create(['admin' => true]));
        User::factory()->create(['email' => 'reader@example.org']);
        $panel = Livewire::test(Console::class, ['project' => 1])->set('email', 'reader@example.org')->call('member')->assertHasNoErrors();
        $member = User::whereEmail('reader@example.org')->firstOrFail();
        $this->assertDatabaseHas('members', ['user_id' => $member->id, 'role' => 'reader']);
        $panel->call('remove', $member->id);
        $this->actingAs($member)->get('/1')->assertForbidden();
    }

    public function test_chart_is_scoped_and_filters_can_be_cleared(): void
    {
        $this->sendEvent(1)->assertCreated();
        $this->travel(25)->hours();
        $this->sendEvent(1)->assertCreated();
        $this->sendEvent(2)->assertCreated();
        $user = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'reader']);
        $this->actingAs($user);
        Livewire::test(Console::class)
            ->assertViewHas('series', fn ($hours) => count($hours) === 24 && array_sum(array_column($hours, 2)) === 1)
            ->set('search', 'missing')->assertSee('Aucun événement')
            ->call('clearFilters')->assertSee('Crash1')->assertDontSee('Crash2');
    }
}
