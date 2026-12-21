<?php

namespace Tests\Feature;

use App\AgentSettings;
use App\CollectorAutomation;
use App\Livewire\Inbox;
use App\Livewire\Panel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        $values = ['inventories' => ['docker'], 'interval' => 20] + AgentSettings::DEFAULTS;
        $report = ['revision' => 1, 'values' => $values, 'standby' => ['docker'], 'ceiling' => 100, 'used' => 0, 'central' => true];
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'App'.$i]);
            DB::table('streams')->insert(['id' => $i, 'name' => 'Stream'.$i, 'project_id' => $i]);
            DB::table('agents')->insert(['id' => $i, 'name' => 'Host'.$i, 'dedicated_to' => $i, 'digest' => hash('sha256', 'token'.$i), 'seen' => now(), 'reported_config' => json_encode($report), 'desired_config' => $i === 1 ? json_encode(['revision' => 1, 'values' => $values]) : null]);
        }
    }

    private function panel()
    {
        return Livewire::test(Panel::class, ['screen' => 'agents']);
    }

    private function discover(array $names): void
    {
        $items = array_map(fn ($name) => ['name' => $name, 'kind' => 'docker', 'source' => 'docker:'.$name], $names);
        DB::table('agents')->where('id', 1)->update(['inventory' => json_encode(array_column($items, 'source')), 'catalog' => json_encode($items)]);
    }

    public function test_preview_atomicity_and_history(): void
    {
        $ui = $this->panel()->set('copyAgent', 1)->set('templateName', 'Web')->call('storeTemplate')
            ->set('hosts', [1, 2])->call('planFleet')->assertSet('preview.2.diff.interval', [15, 20]);
        DB::table('agents')->where('id', 1)->update(['reported_config' => null]);
        $ui->call('planFleet', true)->assertHasErrors('hosts');
        $this->assertDatabaseHas('agents', ['id' => 2, 'desired_config' => null]);
        $ui->set('hosts', [2])->call('planFleet')->call('planFleet', true)->assertHasNoErrors();
        $config = AgentSettings::current(DB::table('agents')->find(2));
        $this->assertSame(1, $config['revision']);
        $this->assertSame(20, $config['values']['interval']);
        $this->assertSame(15, $config['history'][0]['values']['interval']);
    }

    public function test_dedication_conflicts_removal_and_future_inventory(): void
    {
        $this->discover(['shop-api', 'shop-ignore', 'other']);
        DB::table('agents')->where('id', 1)->update(['ignored' => '["docker:shop-ignore"]']);
        $ui = $this->panel()->set('hosts', [1])->set('operation', 'rule')->set('pattern', 'shop-*')
            ->set('destination', 2)->call('planFleet')->assertSet('preview.1.blocked', true)->call('planFleet', true)->assertHasErrors('hosts');
        $ui->set('destination', 1)->call('planFleet')->assertSet('preview.1.count', 1)->call('planFleet', true);
        CollectorAutomation::run();
        $this->assertDatabaseCount('agent_routes', 1);
        $route = DB::table('agent_routes')->first();
        $this->assertSame('docker:shop-api', $route->source);
        $this->post('/admin/agents', ['agent' => 1, 'action' => 'remove', 'route' => $route->id])->assertRedirect();
        $ui->set('hosts', [1])->set('pattern', 'shop-db*')->call('planFleet')->call('planFleet', true);
        $this->discover(['shop-api', 'shop-db', 'shop-search']);
        CollectorAutomation::run();
        CollectorAutomation::run();
        $this->assertDatabaseCount('agent_routes', 1);
        $this->assertDatabaseHas('agent_routes', ['source' => 'docker:shop-search', 'stream_id' => 1]);
        DB::table('streams')->where('id', 1)->update(['api_only' => true]);
        $this->discover(['shop-more']);
        CollectorAutomation::run();
        $this->assertDatabaseCount('agent_routes', 1);
    }

    public function test_notification_is_private_and_deduplicated(): void
    {
        $other = User::factory()->create(['admin' => false]);
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $other->id, 'role' => 'admin']);
        $this->discover(['existing']);
        $this->panel()->set('hosts', [1])->set('operation', 'watch')->call('planFleet')->call('planFleet', true);
        CollectorAutomation::run();
        $this->assertDatabaseCount('discovery_alerts', 0);
        $this->discover(['existing', 'private-app']);
        CollectorAutomation::run();
        CollectorAutomation::run();
        $this->assertDatabaseCount('discovery_alerts', 1);
        Livewire::test(Inbox::class)->assertSee('private-app')->call('read', 1, true, true, true)->assertViewHas('count', 0);
        $this->actingAs($other);
        Livewire::test(Inbox::class)->assertDontSee('private-app');
        Livewire::test(Panel::class,['screen' => 'profile'])->call('planFleet')->assertForbidden();
    }
}
