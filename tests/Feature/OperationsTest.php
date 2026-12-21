<?php

namespace Tests\Feature;

use App\Livewire\Workspace;
use App\Models\User;
use App\Operations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['admin' => true]));
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project '.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Backend API', 'digest' => hash('sha256', 'key'.$i)]);
        }
    }

    private function event($message, $stream = 1)
    {
        $this->withToken('key'.$stream)->postJson('/api/v1/events', [
            'message' => $message, 'level' => 'error', 'request_id' => 'checkout-101', 'release' => '1.2', 'http_status' => 500,
        ])->assertCreated();
    }

    public function test_tail_search_pause_and_saved_filters()
    {
        $this->event('Payment error');
        $this->event('Private event', 2);
        $tail = Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'tail'])
            ->set('expression', 'level:error status:500 env:production release:1.2 stream:"Backend API" request_id:checkout-101')
            ->assertSee('Payment error')->assertDontSee('Private event')
            ->set('name', 'Checkout')->call('saveSearch')->assertHasNoErrors()->call('freeze');
        $this->event('Second event');
        $tail->call('$refresh')->assertDontSee('Second event')->call('freeze')->assertSee('Second event')
            ->set('expression', 'status:403')->assertDontSee('Payment error')->call('applySearch', 1)->assertSee('Payment error');
        $tail->set('name', 'Shared example')->set('shared', true)->call('saveSearch');
        $reader = User::factory()->create();
        DB::table('members')->insert(['user_id' => $reader->id, 'project_id' => 1, 'role' => 'reader']);
        $this->actingAs($reader)->get('/1/ops/tail')->assertOk()->assertSee('Shared example')->assertDontSee('Checkout');
        $this->get('/2/ops/tail')->assertForbidden();
        Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'tail'])->call('applySearch', 1)->assertNotFound();
        Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'monitors'])->call('addMonitor')->assertForbidden();
    }

    public function test_monitor_transitions_and_delivery()
    {
        $this->postJson('/notifications', ['project_id' => 1, 'channel' => 'email', 'monitor_alerts' => true])->assertSessionHasNoErrors();
        $panel = Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'monitors'])->set('stream', 1)->set('minutes', 2);
        foreach (['count', 'cron', 'heartbeat'] as $kind) {
            $panel->set('kind', $kind)->set('name', $kind)->set('threshold', 2)->call('addMonitor')->assertHasNoErrors();
        }
        $this->event('Failure');
        Operations::check();
        $this->assertDatabaseCount('monitor_notices', 0);
        $this->event('Failure');
        Operations::check();
        $this->assertDatabaseHas('monitors', ['kind' => 'count', 'firing' => true]);
        $this->assertDatabaseCount('monitor_notices', 1);
        Operations::deliver();
        Operations::check();
        $this->assertDatabaseCount('monitor_notices', 0);
        $this->travel(3)->minutes();
        Operations::check();
        $this->assertDatabaseHas('monitors', ['kind' => 'count', 'firing' => false]);
        $this->assertDatabaseHas('monitors', ['kind' => 'heartbeat', 'firing' => true]);
        $this->assertDatabaseHas('monitors', ['kind' => 'cron', 'firing' => true]);
        $this->withToken('key2')->postJson('/api/v1/checkins', ['name' => 'cron', 'result' => 'ok'])->assertNotFound();
        $this->withToken('key1')->postJson('/api/v1/checkins', ['name' => 'cron', 'result' => 'ok'])->assertNoContent();
        $this->withToken('key1')->postJson('/api/v1/heartbeat')->assertNoContent();
        Operations::check();
        $this->assertSame(0, DB::table('monitors')->where('firing', true)->count());
        $this->withToken('key1')->postJson('/api/v1/checkins', ['name' => 'cron', 'result' => 'failed'])->assertNoContent();
        Operations::check();
        $this->assertDatabaseHas('monitors', ['kind' => 'cron', 'firing' => true]);
        $panel->call('removeMonitor', 2);
        $this->assertDatabaseCount('monitors', 2);
    }

    public function test_monitor_delivery_is_opt_in_and_checks_ownership()
    {
        $this->postJson('/notifications', ['project_id' => 1, 'channel' => 'email'])->assertSessionHasNoErrors();
        Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'monitors'])
            ->set('stream', 1)->set('name', 'Signal')->set('kind', 'heartbeat')->call('addMonitor')->assertHasNoErrors();
        $this->travel(6)->minutes();
        Operations::check();
        $this->assertDatabaseCount('monitor_notices', 0);
        $this->post('/notifications/1/monitors', ['monitor_alerts' => 1])->assertRedirect();
        $this->withToken('key1')->postJson('/api/v1/heartbeat')->assertNoContent();
        Operations::check();
        $this->assertDatabaseCount('monitor_notices', 1);
        $this->actingAs(User::factory()->create())->post('/notifications/1/monitors', ['monitor_alerts' => 0])->assertNotFound();
    }

    public function test_pausing_keeps_the_last_displayed_row_during_concurrent_ingestion()
    {
        $this->event('First message');
        $tail = Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'tail'])->assertSee('First message');
        $this->event('Later message');
        $tail->call('freeze', 1)->assertSee('First message')->assertDontSee('Later message');
    }

    public function test_deployments_and_volume()
    {
        $this->withToken('key1')->postJson('/api/v1/deployments', ['release' => '1.2', 'environment' => 'production'])->assertCreated();
        $this->event('Payment error');
        $this->get('/1/ops/releases')->assertOk()->assertSee('1.2')->assertSee('100%');
        $this->get('/2/ops/releases')->assertOk()->assertDontSee('100%');
        $this->get('/1/ops/volume')->assertOk()->assertSee('Backend API')->assertDontSee('<meter', false)->assertSee('100 %');
        $this->get('/1?detail=1')->assertOk()->assertSee('request_id%3Acheckout-101');
        $this->get('/1/ops/monitors')->assertOk();
    }
}
