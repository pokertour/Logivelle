<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecoveryFailureTest extends TestCase
{
    use DatabaseMigrations;

    public function test_admin_namespace_is_reserved_and_responses_are_private(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        foreach (app('router')->getRoutes() as $route) {
            if (preg_match('~^admin(?:/|$)~', $route->uri()) && !str_contains($route->uri(), '{')) {
                $this->call($route->methods()[0], '/'.$route->uri())->assertForbidden();
            }
        }
        $this->actingAs(User::factory()->create(['admin'=>true]))->get('/admin/health')
            ->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_storage_full_rolls_back_agent_receipt_and_replay_is_safe(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite page limit simulation');
        }
        DB::table('projects')->insert(['name'=>'demo']);
        DB::table('streams')->insert(['name'=>'demo','project_id'=>1]);
        DB::table('agents')->insert(['name'=>'node','digest'=>hash('sha256','demo')]);
        DB::table('agent_routes')->insert(['agent_id'=>1,'stream_id'=>1,'source'=>'demo']);
        $url = '/api/v1/agents/1/logs/batch';
        $data = ['delivery_id'=>str_repeat('a',32),'logs'=>array_fill(0,40,str_repeat('x',2000)), 'environment'=>'test','origin'=>'demo'];
        $pdo = DB::connection()->getPdo();
        $max = $pdo->query('PRAGMA max_page_count')->fetchColumn();
        $pages = $pdo->query('PRAGMA page_count')->fetchColumn();
        $pdo->exec("PRAGMA max_page_count=$pages");
        try {
            $this->withToken('demo')->postJson($url,$data)->assertServerError();
        } finally {
            $pdo->exec("PRAGMA max_page_count=$max");
        }
        $this->assertDatabaseCount('events',0);
        $this->assertDatabaseCount('delivery_receipts',0);
        for ($i=0; $i<2; $i++) {
            $this->withToken("demo")->postJson($url,$data)->assertCreated();
        }
        $this->assertDatabaseCount("events",40);
        $this->assertDatabaseCount("delivery_receipts",1);
    }
}
