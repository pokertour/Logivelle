<?php

namespace Tests\Feature;

use App\Intelligence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['admin' => true]));
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project '.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Stream '.$i, 'digest' => hash('sha256', 'key'.$i)]);
            DB::table('issues')->insert(['id' => $i, 'stream_id' => $i, 'fingerprint' => hash('sha256', 'issue'.$i)]);
        }
    }

    private function event(int $project, int $seconds, array $extra = []): int
    {
        return DB::table('events')->insertGetId($extra + ['issue_id' => $project, 'environment' => 'prod', 'level' => 'info', 'message' => 'Example '.$project, 'received' => now()->subSeconds($seconds), 'payload' => '{}']);
    }

    public function test_timeline_respects_evidence_and_live_membership(): void
    {
        $id = $this->event(1, 10, ['request_id' => 'trace1', 'field_ip' => '192.0.2.1', 'field_user' => 'demo']);
        $this->event(2, 300, ['facets' => '{"context.trace_id":"trace1"}']);
        $this->event(2, 30, ['field_ip' => '192.0.2.1']);
        $this->event(2, 12, ['field_user' => 'demo']);
        $this->event(2, 9);
        $this->event(2, 8, ['environment' => 'test', 'request_id' => 'trace1']);
        $this->event(2, 50, ['field_user' => 'demo']);
        $this->event(2, 311, ['request_id' => 'trace1']);
        $report = Intelligence::timeline(auth()->user(), 1, $id, true);
        $this->assertSame(['Request or trace', 'Same IP', 'Same account', 'Selected event', 'Nearby in time'], array_column($report['events'], 'reason'));
        $this->get('/1/intelligence?event='.$id)->assertOk()->assertSee('Example 2');
        $user = User::factory()->create();
        DB::table('members')->insert(['user_id' => $user->id, 'project_id' => 1, 'role' => 'reader']);
        $this->actingAs($user)->get('/1/intelligence?event='.$id)->assertOk()->assertDontSee('Example 2');
        $this->get('/2/intelligence')->assertForbidden();
    }

    public function test_large_windows_keep_exact_counts_without_inventing_novelty(): void
    {
        $this->event(1, 3900);
        $this->event(1, 10, ['facets' => '{"exception.class":"Example"}']);
        foreach ([10, 800] as $age) {
            $data = ['issue_id' => 1, 'level' => 'info', 'message' => 'traffic', 'environment' => 'prod', 'payload' => '{}', 'received' => now()->subSeconds($age)];
            for ($n = 0; $n < 20; $n++) {
                DB::table('events')->insert(array_fill(0, 100, $data));
            }
        }
        $r = Intelligence::anomalies(auth()->user(), 1);
        $this->assertSame(2001, $r['volume']);
        $this->assertTrue($r['limited']);
        $this->assertCount(30, $r['recent']);
        $this->assertSame([], $r['signals']);
    }

    public function test_explained_signals(): void
    {
        $this->assertFalse(Intelligence::anomalies(auth()->user(), 1)['ready']);
        for ($i = 0; $i < 30; $i++) {
            $this->event(1, 601 + $i * 120, ['facets' => '{"geo.country_code":"FR","geo.asn":"AS1"}']);
            if ($i < 10) {
                foreach ([1, 2] as $week) {
                    $this->event(1, 604800 * $week + 100);
                }
            }
        }
        $this->assertContains('Silent stream', array_column(Intelligence::anomalies(auth()->user(), 1)['signals'], 'kind'));
        for ($i = 0; $i < 30; $i++) {
            $this->event(1, 100, ['level' => 'error', 'facets' => '{"exception.class":"Timeout","geo.country_code":"CA","geo.asn":"AS2"}']);
        }
        $r = Intelligence::anomalies(auth()->user(), 1);
        $this->assertEqualsCanonicalizing(['Error spike', 'New exception', 'New country', 'New ASN', 'Unusual weekly activity'], array_column($r['signals'], 'kind'));
        $this->assertSame(90, $r['signals'][0]['score']);
        $this->get('/1/intelligence')->assertOk();
    }
}
