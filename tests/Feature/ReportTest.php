<?php

namespace Tests\Feature;

use App\Livewire\Inbox;
use App\Livewire\ReportDesk;
use App\Models\User;
use App\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->setDate(2028, 3, 1)->setTime(7, 15));
        $this->actingAs(User::factory()->create(['locale' => 'en']));
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Shop'.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Stream'.$i, 'digest' => hash('sha256', 'key'.$i)]);
            $this->withToken('key'.$i)->postJson('/api/v1/events', ['message' => 'Private raw message', 'level' => 'error'])->assertCreated();
        }
        DB::table('members')->insert(['user_id' => auth()->id(), 'project_id' => 1, 'role' => 'reader']);
        DB::table('events')->update(['received' => '2028-02-29 23:59:59']);
    }

    public function test_report_windows_and_exports_are_scoped(): void
    {
        $this->withToken('key1')->postJson('/api/v1/events', ['message' => 'Boundary', 'level' => 'error'])->assertCreated();
        $data = Reports::build(auth()->user(), 0, 'monthly');
        $this->assertSame('2028-02-01', $data['from']);
        $this->assertSame('2028-01-01', $data['previous_from']);
        $this->assertEquals(['events' => 1, 'incidents' => 1, 'errors' => 1], $data['current']);
        $this->assertCount(1, $data['sources']);
        $this->get('/reports')->assertOk()->assertSee('action="/reports/export/pdf"',false)->assertSee('name="date" value="2028-02-28"',false);
        $this->get('/reports?application=1&cadence=daily')->assertOk()->assertSee('Stream1')->assertDontSee('Shop2')->assertDontSee('Private raw message');
        $args = '?date=2028-03-01&compare=1&cadence=monthly&application=';
        $this->get('/reports/export/html'.$args.'0')->assertOk()->assertSee('Shop1')->assertDontSee('Shop2')->assertDontSee('Private raw message');
        $this->get('/reports/export/pdf'.$args.'2')->assertForbidden();
        $pdf = $this->get('/reports/export/pdf'.$args.'1')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_schedules_check_ownership_and_live_membership(): void
    {
        Http::fake(['ntfy.sh/*' => Http::response([], 200)]);
        $id = DB::table('subscriptions')->insertGetId(['project_id' => 1, 'user_id' => auth()->id(), 'channel' => 'ntfy', 'critical' => false, 'settings' => encrypt(['topic' => 'demo', 'password' => 'dummy'])]);
        $desk = Livewire::test(ReportDesk::class)->set('application', 1)->set('channel', $id)->set('cadence', 'monthly')->call('schedule')->call('schedule');
        $this->assertDatabaseCount('report_schedules', 1);
        $this->assertDatabaseHas('report_schedules', ['next_at' => '2028-03-01 08:00:00']);
        Reports::run();
        Http::assertNothingSent();
        $this->travel(1)->hours();
        Reports::run();
        Reports::run();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Events  1') && ! str_contains($r->body(), 'Private raw message') && str_contains($r->body(), '/reports?application=1'));
        $this->assertDatabaseHas('alert_history', ['result' => 'Sent', 'report_key' => 'monthly|2028-03-01|1']);
        DB::table('members')->delete();
        $this->travel(32)->days();
        Reports::run();
        Http::assertSentCount(1);
        $this->actingAs(User::factory()->create(['admin' => true]));
        Livewire::test(ReportDesk::class)->set('application', 1)->set('channel', $id)->call('schedule')->assertForbidden();
        Livewire::test(ReportDesk::class)->call('remove', DB::table('report_schedules')->value('id'))->assertNotFound();
    }

    public function test_retry_keeps_closed_period_and_does_not_change_incident_cooldown(): void
    {
        Http::fake(['ntfy.sh/*' => Http::sequence()->pushStatus(503)->pushStatus(200)]);
        $id = DB::table('subscriptions')->insertGetId(['project_id' => 1, 'user_id' => auth()->id(), 'channel' => 'ntfy', 'critical' => false, 'settings' => encrypt(['topic' => 'demo', 'password' => 'dummy'])]);
        $desk = Livewire::test(ReportDesk::class)->set('application', 1)->set('channel', $id)->set('cadence', 'daily')->set('compare', false)->call('schedule');
        $this->travel(1)->hours();
        Reports::run();
        $row = DB::table('alert_history')->where('result', 'Failed')->sole();
        $this->travel(1)->day();
        Livewire::test(Inbox::class)->call('retry', $row->id)->assertOk();
        $this->assertDatabaseHas('alert_history', ['result' => 'Sent', 'report_key' => 'daily|2028-03-01|0']);
        $this->assertDatabaseHas('subscriptions', ['id' => $id, 'sent_at' => null]);
        Http::assertSentCount(2);
        $this->assertSame(Http::recorded()[0][0]->body(), Http::recorded()[1][0]->body());
        auth()->user()->forceFill(['quiet_start' => '06:00', 'quiet_end' => '09:00'])->save();
        Reports::run();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('alert_history', ['result' => 'Quiet hours']);
        $desk->call('remove',DB::table('report_schedules')->value('id'))->assertOk();
        $this->assertDatabaseCount('report_schedules',0);
    }
}
