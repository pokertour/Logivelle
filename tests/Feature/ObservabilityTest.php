<?php

namespace Tests\Feature;

use App\Livewire\Inbox;
use App\Models\User;
use App\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ObservabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'Shop API', 'digest' => hash('sha256', 'demo')]);
    }

    public function test_inbox_is_personal_and_access_is_checked_again()
    {
        $reader = User::factory()->create();
        DB::table('members')->insert(['user_id' => $reader->id, 'project_id' => 1, 'role' => 'reader']);
        for ($i = 0; $i < 2; $i++) {
            $this->withToken('demo')->postJson('/api/v1/events', ['message' => 'Timeout', 'level' => 'error'])->assertCreated();
        }
        $this->assertDatabaseCount('notices', 2);
        $adminNotice = Notices::mine()->first();
        $this->actingAs($reader)->get('/inbox')->assertOk()->assertSee('?incident=');
        Livewire::test(Inbox::class)->call('read', $adminNotice->id)->assertOk()->call('read')->assertOk();
        $this->assertDatabaseHas('notices', ['id' => $adminNotice->id, 'read_at' => null]);
        $this->assertEquals(0, Notices::mine()->whereNull('read_at')->count());
        $this->get('/admin/health')->assertForbidden();
        $this->get('/1/diagnostics')->assertOk();
        DB::table('members')->delete();
        $this->get('/inbox')->assertDontSee('?incident=');
        $this->get('/1/diagnostics')->assertForbidden();
        $this->get('/1/incidents')->assertForbidden();
    }

    public function test_status_buckets_are_scoped()
    {
        $this->withToken('wrong')->postJson('/api/v1/events', [])->assertUnauthorized();
        $this->withToken('demo')->postJson('/api/v1/events', [])->assertUnprocessable();
        $this->get('/admin/health')->assertOk()->assertSee('HTTP 401')->assertDontSee('HTTP 422');
        $this->get('/1/diagnostics')->assertOk()->assertSee('HTTP 422')->assertDontSee('HTTP 401')->assertDontSee(hash('sha256', 'demo'));
        $this->travel(25)->hours();
        $this->get('/1/diagnostics')->assertDontSee('HTTP 422');
    }
}
