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

    public function test_dynamic_monitor_maintenance_escalation_and_rate_limit(): void
    {
        $this->freezeSecond();
        $panel = Livewire::test(Workspace::class, ['project'=>1,'tab'=>'monitors'])
            ->set('stream',1)->set('name','Checkout')->set('threshold',1)
            ->set('geoQuery','status>=500 AND message~"Failure" OR status=504')
            ->set('multiplier',2)->set('escalation',1)->set('cooldown',30)
            ->call('addMonitor')->assertHasNoErrors();
        for ($i=0;$i<6;$i++) {
            $this->event('Failure');
        }
        DB::table('events')->update(['received'=>now()->subMinutes(14)]);
        $this->event('Other');
        $this->event('Failure');
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>false]);
        $panel->call('maintenance',1,now()->format('Y-m-d\TH:i'),now()->addMinute()->format('Y-m-d\TH:i'))->assertHasNoErrors();
        $this->event('Failure');
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>false]);
        $this->travel(1)->minute();
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>true]);
        $this->travel(1)->minute();
        Operations::check();
        Operations::check();
        $this->assertEquals(1,DB::table('notices')->where('kind','Monitor escalated')->count());
        $this->travel(4)->minutes();
        Operations::check();
        for ($i=0;$i<4;$i++) {
            $this->event('Failure');
        }
        Operations::check();
        $history=json_decode(DB::table('monitors')->value('transitions'),true);
        $this->assertCount(4,$history);
        $this->assertTrue($history[0]['limited']);
        $this->assertEquals(2,$history[3]['threshold']);
        $panel->call('$refresh')->assertSee(__('Monitor escalated'))->call('updatePolicy',1,4,0,10)->assertHasNoErrors();
        $this->assertDatabaseHas('monitors',['id'=>1,'multiplier'=>4,'cooldown'=>10]);
        $this->actingAs(User::factory()->create(['admin'=>true]));
        Livewire::test(Workspace::class,['project'=>2,'tab'=>'monitors'])->call('maintenance',1)->assertNotFound();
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

    public function test_explorer_combines_json_numeric_filters_and_scopes_disjunctions(): void
    {
        $this->withToken('key1')->postJson('/api/v1/events', [
            'message'=>'Slow checkout 100%', 'level'=>'error', 'http_status'=>503,
            'context'=>['duration_ms'=>952,'client'=>['region'=>'north west']],
            'tags'=>['method'=>'POST'],
        ])->assertCreated();
        $this->event('Fast checkout 100x');
        $this->event('Hidden',2);
        $find=fn ($term)=>Operations::search(Operations::events(1),$term)->pluck('e.id')->all();
        $this->assertSame([1],$find('level:error AND status:>=500 context.duration_ms>500 tags.method:POST'));
        $this->assertSame([1],$find('context.client.region:"north west"'));
        $this->assertSame([1],$find('100% OR Hidden'));
        $this->assertSame([2],$find('checkout NOT tags.method:POST'));
        $this->assertSame([],$find('level:error OR'));
        $this->assertSame([],$find('context.duration_ms>1000'));
        DB::table('events')->update(['facets'=>null]);
        \App\Archive::compact();
        $this->artisan('logivelle:index-fields')->assertSuccessful();
        $this->assertSame([1],$find('tags.method:POST'));
        $this->event('Échec de connexion');
        $this->assertCount(1, $find('échec'));
        $this->assertCount(1, $find('"Échec de connexion"'));
    }

    public function test_pinned_search_and_suggestions_are_scoped(): void
    {
        $this->event('Checkout');
        $this->event('Other',2);
        DB::table('events')->where('id',2)->update(['facets'=>json_encode(['context.private'=>'hidden'])]);
        $console = Livewire::test(\App\Livewire\Console::class,['project'=>1]);
        $options = $console->instance()->completions();
        $this->assertSame(['500'],$options['status']);
        $this->assertArrayNotHasKey('context.private',$options);
        $console->call('rememberQuery','level:error')->assertViewHas('recentQueries',['level:error'])
            ->set('pinFilters',true)->set('chartType','count')->call('addCard')
            ->set('search','level:info')->assertViewHas('charts',[1])->assertViewHas('stats',fn($s)=>$s->total===0)
            ->call('inspectCard',0)->assertSet('search','level:error')
            ->call('preset','Laravel')->assertSet('cards.1.field','level')
            ->call('customize',1,'Top levels',3)->call('arrange',1,'duplicate')
            ->assertSet('cards.2.title','Top levels')->call('customize',2,'More levels',12)
            ->set('viewName','Team')->set('shareView',true)->call('saveView')->call('favorite')
            ->assertViewHas('views',fn($v)=>$v->first()->starred==1);
        $reader=User::factory()->create();
        DB::table('members')->insert(['user_id'=>$reader->id,'project_id'=>1,'role'=>'reader']);
        $this->actingAs($reader);
        $readerView=Livewire::test(\App\Livewire\Console::class,['project'=>1])->call('openView',$console->get('viewId'))
            ->assertSet('cards.1.rows',3)->assertSet('cards.2.rows',12)->assertSee('Top levels')
            ->assertViewHas('views',fn($v)=>$v->first()->starred==0)->assertViewHas('recentQueries',[])
            ->call('favorite')->assertViewHas('views',fn($v)=>$v->first()->starred==1);
        DB::table('members')->delete();
        $readerView->call('completions')->assertForbidden();
    }

    public function test_dashboard_rotation_and_filtered_comparison(): void
    {
        $this->freezeSecond();
        $this->event('Older');
        DB::table('events')->update(['received'=>now()->subHours(25)]);
        $this->event('Other',2);
        $this->event('Today');
        $board = Livewire::test(\App\Livewire\Console::class,['project'=>1])
            ->set('compare',true)->assertViewHas('previous',fn($s)=>$s->total===1 && $s->errors===1)
            ->set('search','Today')->assertViewHas('previous',fn($s)=>$s->total===0)
            ->call('addCard')->call('arrange',0,'width',3)->call('arrange',0,'pin')
            ->set('viewName','A')->call('saveView')->call('favorite');
        $a = $board->get('viewId');
        $board->call('arrange',0,'unpin')->call('arrange',0,'width',1)
            ->set('viewName','B')->call('saveView')->call('favorite');
        $b = $board->get('viewId');
        $board->call('openView',0)->set('env','unsaved')->call('nextScreen')
            ->assertSet('viewId',$a)->assertSet('compare',true)->assertSet('cards.0.width',3)
            ->assertSet('cards.0.filters.search','Today')
            ->call('nextScreen')->assertSet('viewId',$b)->assertSet('cards.0.width',1)
            ->call('nextScreen')->assertSet('viewId',$a)->call('stopScreens')
            ->assertSet('viewId',null)->assertSet('env','unsaved')->assertSet('compare',false);
        Livewire::test(\App\Livewire\Console::class,['project'=>2])->call('nextScreen')->assertSet('viewId',null);
    }

    public function test_saved_dashboards_scope_and_restore(): void
    {
        $this->event('Checkout');
        $class=\App\Livewire\Console::class;
        $board=Livewire::test($class,['project'=>1])
            ->set('search','level:error')->set('dimension','stream')->call('addCard')
            ->set('dimension','level')->call('addCard')->call('arrange',1,'move',0)
            ->call('arrange',0,'resize')->set('viewName','Checkout team')->set('shareView',true)
            ->call('period','7d')->call('saveView')->assertHasNoErrors();
        $id=$board->get('viewId');
        $board->call('openView',0)->assertSet('cards',[])->call('openView',$id)
            ->assertSet('since','7d')->assertSet('cards.0.field','level')->assertSet('cards.0.wide',true)
            ->call('refine','stream','Backend API',true)->assertViewHas('stats',fn($s)=>$s->total===0);
        Livewire::test($class,['project'=>2])->call('openView',$id)->assertStatus(404);
        $reader=User::factory()->create();
        DB::table('members')->insert(['project_id'=>1,'user_id'=>$reader->id,'role'=>'reader']);
        $this->actingAs($reader);
        Livewire::test($class,['project'=>1])->call('openView',$id)->assertSet('search','level:error')
            ->call('deleteView')->assertForbidden();
    }
    public function test_preview_silence_maintenance_and_scope(): void
    {
        $this->freezeSecond();
        $this->event('Failure');
        $panel = Livewire::test(Workspace::class,['project'=>1,'tab'=>'monitors'])
            ->set('stream',1)->set('threshold',1)->call('addMonitor',true)->assertSet('simulation.0', true);
        $this->assertDatabaseCount('monitors',0);
        $panel->set('kind','silence')->call('addMonitor',true)->assertSet('simulation.0',false)
            ->set('name','Silent')->call('addMonitor')->assertHasNoErrors()
            ->call('scheduleWindow',1,now()->format('Y-m-d\TH:i'),now()->addHour()->format('Y-m-d\TH:i'))->assertHasNoErrors();
        $this->travel(6)->minutes();
        DB::table('streams')->update(['heartbeat'=>now()]);
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>false]);
        $panel->call('cancelWindow',DB::table('alert_windows')->value('id'));
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>true]);
        $this->event('Back');
        Operations::check();
        $this->assertDatabaseHas('monitors',['firing'=>false]);
        $panel->call('scheduleWindow',2,'','')->assertForbidden();
        $u=User::factory()->create();
        DB::table('members')->insert(['user_id'=>$u->id,'project_id'=>1,'role'=>'reader']);
        $this->actingAs($u);
        Livewire::test(Workspace::class,['project'=>1,'tab'=>'monitors'])->call('alertPolicy',1,2)->assertForbidden();
    }

    public function test_digest_and_unclaimed_incident(): void
    {
        $this->freezeSecond();
        $this->postJson('/notifications',['project_id'=>1,'channel'=>'email'])->assertSessionHasNoErrors();
        Livewire::test(Workspace::class,['project'=>1,'tab'=>'monitors'])->call('alertPolicy',2,5);
        $this->event('Failure');
        $this->event('Failure');
        $this->event('Lost connection');
        \App\Alerts::flush();
        $this->assertDatabaseCount('alert_history',0);
        $this->travel(3)->minutes();
        \App\Alerts::flush();
        $this->assertDatabaseHas('alert_history',['total'=>2,'result'=>'Sent']);
        DB::table('issues')->where('id',DB::table('issues')->min('id'))->update(['assignee'=>auth()->id()]);
        $this->travel(3)->minutes();
        \App\Alerts::escalate();
        \App\Alerts::escalate();
        \App\Alerts::flush();
        $this->assertSame(1,DB::table('notices')->where('kind','Unclaimed incident')->count());
        $this->assertDatabaseHas('alert_history',['label'=>'Unclaimed incident','total'=>1]);
    }

    public function test_quiet_hours_and_private_retry(): void
    {
        $this->travelTo(now()->setTime(23,30));
        $this->postJson('/notifications',['project_id'=>1,'channel'=>'email'])->assertSessionHasNoErrors();
        $panel=Livewire::test(\App\Livewire\Inbox::class)->call('quiet','22:00','06:00');
        $sub=DB::table('subscriptions')->first();
        $this->assertFalse(\App\Alerts::send($sub));
        $this->assertDatabaseHas('alert_history',['result'=>'Quiet hours']);
        $this->travel(7)->hours();
        $sub->settings='broken';
        $this->assertFalse(\App\Alerts::send($sub));
        $id=DB::table('alert_history')->where('result','Failed')->value('id');
        $panel->set('showHistory',true)->call('retry',$id)->assertOk();
        $this->assertDatabaseHas('alert_history',['result'=>'Sent']);
        $this->assertFalse(\App\Alerts::send($sub));
        $id=DB::table('alert_history')->max('id');
        $this->actingAs(User::factory()->create(['admin'=>true]));
        Livewire::test(\App\Livewire\Inbox::class)->call('retry',$id)->assertNotFound();
    }

    public function test_maintenance_filters_only_matching_stream_from_pending_digest(): void
    {
        $this->postJson('/notifications',['project_id'=>1,'channel'=>'email'])->assertSessionHasNoErrors();
        DB::table('streams')->insert(['id'=>5,'name'=>'Other','project_id'=>1,'digest'=>hash('sha256','other')]);
        \App\Alerts::queue(1,false,1,3);
        \App\Alerts::queue(1,false,5,2);
        DB::table('alert_windows')->insert(['project_id'=>1,'stream_id'=>1,'starts'=>now()->subMinute(),'ends'=>now()->addHour()]);
        \App\Alerts::flush();
        $this->assertDatabaseHas('alert_history',['total'=>2,'result'=>'Sent']);
        $this->assertDatabaseCount('deliveries',0);
        DB::table('alert_windows')->update(['stream_id'=>null]);
        \App\Alerts::queue(1,true,5);
        $this->assertDatabaseCount('deliveries',0);
    }

    public function test_archive_search_and_disk_trend(): void
    {
        $this->event('Archive proof');
        $this->event('Archive proof',2);
        $this->assertSame(0,\App\Archive::compact());
        $component=Livewire::test(Workspace::class,['project'=>1,'tab'=>'volume'])
            ->set('archiveTerm','archive proof')->call('searchArchive')
            ->assertSet('archiveResults.checked',1)->assertSet('archiveResults.hits.0.id',1);
        $this->assertCount(1,$component->get('archiveResults')['hits']);
        DB::table('log_blocks')->update(['checksum'=>str_repeat('0',64)]);
        $component->call('searchArchive')->assertSet('archiveResults.failed',1)->assertSet('archiveResults.hits',[]);
        $this->assertSame(9.0,\App\DiskTrend::estimate([0=>1000],900,86400));
        $this->assertNull(\App\DiskTrend::estimate([0=>1000],900,86399));
        $this->assertNull(\App\DiskTrend::estimate([0=>1000],1000,86400));
    }
}
