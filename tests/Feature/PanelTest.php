<?php

namespace Tests\Feature;

use App\Livewire\Inbox;
use App\Livewire\Panel;
use App\Models\User;
use App\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        DB::table('projects')->insert([['id' => 1, 'name' => 'Shop'], ['id' => 2, 'name' => 'Web']]);
    }

    public function test_panel_responses_preserve_validation_and_permissions(): void
    {
        $this->withHeader('X-Logivelle-Panel', '1');
        $this->postJson('/admin/agents', ['action' => 'create', 'name' => 'Collector'])->assertOk()->assertJsonMissingPath('agent_key')->assertSessionHas('agent_key');
        $this->postJson('/admin/agents', ['action' => 'create', 'name' => 'Collector'])->assertUnprocessable();
        Http::fake(['*' => Http::response([], 403)]);
        $this->postJson('/admin/tools', ['action' => 'check'])->assertUnprocessable()->assertJsonPath('message', __('Check failed. Verify GitHub access.'));
        $this->actingAs(User::factory()->create())->postJson('/admin/agents', ['action' => 'create', 'name' => 'Other'])->assertForbidden();
        Livewire::test(Panel::class, ['screen' => 'agents'])->assertForbidden();
    }

    public function test_live_channel_actions_are_scoped_to_the_owner(): void
    {
        $this->post('/notifications', ['project_id' => 1, 'channel' => 'email']);
        $id = DB::table('subscriptions')->value('id');
        Livewire::test(Panel::class, ['screen' => 'notifications'])->call('monitorAlerts', $id, true)->assertDispatched('toast');
        $this->actingAs(User::factory()->create());
        Livewire::test(Panel::class, ['screen' => 'notifications'])->call('unsubscribe', $id);
        $this->assertDatabaseHas('subscriptions', ['id' => $id, 'monitor_alerts' => true]);
    }

    public function test_read_state_and_pagination_follow_the_selected_source(): void
    {
        for ($i = 0; $i < 21; $i++) {
            Notices::publish(1, 'Monitor triggered', monitor: 'Sensor '.$i);
        }
        Notices::publish(2, 'Monitor recovered', monitor: 'Other app');
        $inbox = Livewire::test(Inbox::class)->set('scope', '1')->set('unread', true)->assertDontSee('Other app')
            ->call('gotoPage', 2)->assertSee('Sensor 0')->call('read', 1)->assertSet('paginators.page', 1);
        $inbox->call('read')->assertSee('All caught up')->call('clearFilters')->assertSee('Other app')
            ->call('read', 1, false, false)->assertDispatched('inbox-updated');
        $this->assertSame(2,Notices::mine()->whereNull('read_at')->count());
    }
}
