<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]))->withSession(['auth.password_confirmed_at' => time()]);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Shop']);
    }

    public function test_admin_controls_membership_and_account_state()
    {
        $member = User::factory()->create();
        $url = '/admin/users/'.$member->id;
        $this->get($url)->assertOk()->assertSee($member->email);
        $this->post('/admin/users/'.auth()->id(), ['action' => 'suspend'])->assertForbidden();
        $this->post($url, ['action' => 'access', 'project_id' => 1, 'role' => 'developer'])->assertRedirect();
        $this->assertDatabaseHas('members', ['user_id' => $member->id, 'role' => 'developer']);
        $this->post($url, ['action' => 'access', 'project_id' => 1, 'role' => 'none'])->assertRedirect();
        $this->assertDatabaseCount('members', 0);
        $this->post($url, ['action' => 'promote'])->assertRedirect();
        $this->assertTrue((bool) User::find($member->id)->admin);
        $this->post($url, ['action' => 'demote'])->assertRedirect();
        $this->post($url, ['action' => 'suspend'])->assertRedirect();
        $this->assertNull(User::find($member->id));
        $this->assertDatabaseHas('security_events', ['action' => 'user.suspend']);
        $this->post($url, ['action' => 'restore'])->assertRedirect();
        $member->refresh();
        $this->actingAs($member)->withSession(['session_version' => 0])->get('/')->assertRedirect('/login');
        $this->actingAs($member)->withSession(['session_version' => $member->session_version, 'auth.password_confirmed_at' => time()])->get('/admin/applications')->assertForbidden();
        $this->post('/admin/users/1', ['action' => 'suspend'])->assertForbidden();
        $this->post('/admin/applications/1', ['action' => 'pause'])->assertForbidden();
    }

    public function test_suspended_account_cannot_log_in()
    {
        $user = User::factory()->create(['password' => 'password']);
        $this->post('/admin/users/'.$user->id, ['action' => 'suspend'])->assertRedirect();
        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_pause_preserves_stream_and_blocks_writes()
    {
        DB::table('streams')->insert(['project_id' => 1, 'name' => 'API', 'digest' => hash('sha256', 'demo')]);
        $this->get('/admin/applications')->assertOk()->assertSee('Shop');
        $this->post('/admin/applications/1', ['action' => 'rename', 'name' => 'Store'])->assertRedirect();
        $this->post('/admin/applications/1', ['action' => 'pause'])->assertRedirect();
        $this->withToken('demo')->postJson('/api/v1/events', ['message' => 'test'])->assertForbidden();
        $this->withToken('demo')->postJson('/api/v1/heartbeat')->assertForbidden();
        $this->assertDatabaseCount('events', 0);
        $this->post('/admin/applications/1', ['action' => 'resume'])->assertRedirect();
        $this->withToken('demo')->postJson('/api/v1/heartbeat')->assertNoContent();
        $this->assertDatabaseHas('projects', ['name' => 'Store']);
    }

    public function test_invitation_binds_only_selected_role()
    {
        $this->post('/admin/invitations', ['email' => 'new@example.org', 'project_id' => 1, 'role' => 'reader']);
        $link = decrypt(session('invitation'));
        auth()->logout();
        $this->post($link, ['name' => 'New', 'role' => 'admin', 'password' => 'twelve-letters', 'password_confirmation' => 'twelve-letters'])->assertRedirect('/login');
        $this->assertDatabaseHas('members', ['project_id' => 1, 'role' => 'reader', 'user_id' => User::whereEmail('new@example.org')->firstOrFail()->id]);
    }
}
