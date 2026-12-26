<?php

namespace Tests\Feature;

use App\Models\User;
use App\Readiness;
use App\RestoreState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_runtime_requires_recent_heartbeat_and_active_admin(): void
    {
        $user = User::factory()->create(['admin' => true]);
        cache()->put('scheduler.last', now()->timestamp);
        $checks = Readiness::checks(true);
        $this->assertTrue($checks['active administrator']);
        $this->assertTrue($checks['scheduler heartbeat']);
        $user->forceFill(['suspended' => true])->save();
        cache()->put('scheduler.last', now()->subMinutes(4)->timestamp);
        $checks = Readiness::checks(true);
        $this->assertFalse($checks['active administrator']);
        $this->assertFalse($checks['scheduler heartbeat']);
        $this->assertArrayNotHasKey('scheduler heartbeat', Readiness::checks(false));
        $this->artisan('logivelle:doctor --json')->assertExitCode(1);
    }

    public function test_restore_invalidates_access_and_cancels_pending_commands(): void
    {
        $user = User::factory()->create(['remember_token' => 'example'])->refresh();
        DB::table('invitations')->insert(['email' => 'test@example.org', 'digest' => hash('sha256','test'), 'expires_at' => now()->addDay()]);
        $agent = DB::table('agents')->insertGetId(['name' => 'test', 'digest' => hash('sha256','agent')]);
        foreach (['queued','running','done'] as $state) {
            DB::table('agent_jobs')->insert(['agent_id' => $agent, 'kind' => 'restart', 'state' => $state]);
        }
        foreach (explode("\n", RestoreState::sql()) as $statement) {
            DB::statement($statement);
        }
        $this->assertNull($user->fresh()->remember_token);
        $this->assertEquals($user->session_version + 1, $user->fresh()->session_version);
        $this->assertDatabaseCount('invitations', 0);
        $this->assertEquals(['failed','failed','done'], DB::table('agent_jobs')->orderBy('id')->pluck('state')->all());
    }
}
