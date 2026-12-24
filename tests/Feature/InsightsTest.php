<?php

namespace Tests\Feature;

use App\Insights;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_patterns_deployments_and_notifications(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['admin' => true]);
        $this->withoutVite()->actingAs($user);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'API', 'digest' => hash('sha256', 'demo')]);
        $error = ['message' => 'Failed login 123', 'level' => 'error', 'environment' => 'prod'];
        $this->withToken('demo')->postJson('/api/v1/events', $error)->assertCreated();
        DB::table('events')->update(['received' => now()->subMinutes(62)]);
        DB::table('deployments')->insert(['stream_id' => 1, 'environment' => 'prod', 'release_name' => 'build1', 'created_at' => now()->subMinutes(3)]);
        for ($i = 0; $i < 30; $i++) {
            $this->withToken('demo')->postJson('/api/v1/events', ['message' => 'Failed login '.($i % 2 + 123)] + $error)->assertCreated();
        }
        $this->travel(1)->second();
        // Simulate the indexed representation after the payload is archived.
        foreach (DB::table('events')->get() as $row) {
            DB::table('issues')->where('id', $row->issue_id)->update(['summary' => $row->message]);
        }
        DB::table('events')->update(['message' => '']);
        $report = Insights::report($user, 1);
        $this->assertSame(30, $report['groups'][0]['hits']);
        $this->assertSame(2, $report['groups'][0]['variants']);
        $this->assertFalse($report['groups'][0]['first_retained']);
        $this->assertSame(30, $report['deployments'][0]->after);
        $this->assertSame(0, $report['deployments'][0]->before);
        $this->assertSame('Volume spike', $report['signals']['change']);
        Insights::scan();
        Insights::scan();
        $this->assertEquals(2, DB::table('notices')->whereIn('kind', ['Volume spike', 'Repeated authentication failures'])->count());
        $this->get('/1/insights')->assertOk()->assertSee('Failed login 123');
        $this->get('/1?sample=2')->assertOk()->assertSee('Failed login 123');
        $this->get('/inbox')->assertOk()->assertSee('/1/insights');
        $this->actingAs(User::factory()->create())->get('/1/insights')->assertForbidden();
    }
}
