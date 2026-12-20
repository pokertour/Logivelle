<?php

namespace Tests\Feature;

use App\Archive;
use App\Livewire\Account;
use App\Livewire\Console;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_browser_headers_and_login_history()
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy')->assertHeader('X-Content-Type-Options', 'nosniff');
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertDatabaseHas('security_events', ['action' => 'login.success', 'actor' => $user->id]);
        $this->withSession(['auth.password_confirmed_at' => time()])->get('/admin/security')->assertForbidden();
    }

    public function test_local_login_counts_as_recent_password_confirmation(): void
    {
        $admin = User::factory()->create(['admin' => true]);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertSessionHas('auth.password_confirmed_at');
        $this->travel(2)->minutes();
        $this->get('/admin/tools')->assertOk();
        $this->get('/admin/agents')->assertOk();
        $this->travel(15)->minutes();
        $this->get('/admin/tools')->assertRedirect('/user/confirm-password');
    }

    public function test_admin_enrollment_and_policy()
    {
        $admin = User::factory()->create(['admin' => true]);
        $this->actingAs($admin)->get('/admin/security')->assertRedirect('/user/confirm-password');
        $this->withSession(['auth.password_confirmed_at' => time()])->get('/admin/security')->assertOk();
        $this->post('/admin/security', ['password_min' => 16, 'admin_mfa' => 1, 'idle_minutes' => 30, 'key_days' => 7, 'mask_fields' => 'phone'])->assertRedirect('/admin/security');
        $this->assertDatabaseHas('security_events', ['action' => 'policy.updated']);
        $this->get('/')->assertRedirect('/security');
        $this->get('/security')->assertOk()->assertSee('2FA');
        $this->post('/user/two-factor-authentication')->assertRedirect();
        $this->assertNotNull($admin->fresh()->two_factor_secret);
        $code = (new Google2FA)->getCurrentOtp(decrypt($admin->fresh()->two_factor_secret));
        $this->post('/user/confirmed-two-factor-authentication', ['code' => $code])->assertSessionHasNoErrors();
        $this->get('/admin/security')->assertOk();
        $this->delete('/user/two-factor-authentication')->assertForbidden();
    }

    public function test_expiry_and_masking()
    {
        DB::table('security_policy')->update(['key_days' => 1, 'mask_fields' => 'phone']);
        DB::table('projects')->insert(['id' => 1, 'name' => 'Main']);
        DB::table('streams')->insert(['id' => 1, 'project_id' => 1, 'name' => 'API']);
        $this->actingAs(User::factory()->create(['admin' => true]));
        $key = null;
        Livewire::test(Console::class, ['project' => 1])->call('rotate', 1)
            ->assertDispatched('key-created', function ($event, $params) use (&$key) {
                $key = $params['token'];

                return true;
            });
        $this->withToken($key)->postJson('/api/v1/events', ['level' => 'info', 'message' => 'Key '.$key, 'context' => ['Phone' => '123456', 'private_key' => 'sensitive']])->assertCreated();
        $payload = DB::table('events')->value('payload');
        foreach ([$key, '123456', 'sensitive'] as $value) {
            $this->assertStringNotContainsString($value, $payload);
        }
        $this->assertDatabaseHas('security_events', ['action' => 'key.rotated']);
        $this->travel(25)->hours();
        $this->withToken($key)->postJson('/api/v1/heartbeat')->assertUnauthorized();
    }

    public function test_session_revoke_and_inactivity()
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['admin' => true]);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->get('/admin/security')->assertOk()->assertDontSee('other-device')->assertSee(hash('sha256', 'other-device'));
        $this->delete('/admin/security/sessions/'.hash('sha256', 'other-device'))->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        DB::table('security_policy')->update(['idle_minutes' => 5]);
        $this->travel(6)->minutes();
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_ftp_is_opt_in_even_for_listed_hosts()
    {
        config(['archives.ftp_hosts' => ['example.org']]);
        $this->assertFalse(config('archives.allow_ftp'));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Host not allowed');
        Archive::probe('ftp', ['host' => 'example.org']);
    }

    public function test_password_policy_and_other_sessions()
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create(['admin' => true]);
        $other = User::factory()->create();
        $this->actingAs($admin);
        DB::table('security_policy')->update(['password_min' => 16]);
        foreach ([$admin, $other] as $user) {
            DB::table('sessions')->insert(['id' => 'other'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        }
        Livewire::test(Account::class)->call('password', 'password', 'short')->assertHasErrors('password')
            ->call('password', 'password', 'A long example password')->assertHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'other'.$admin->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other'.$other->id]);
    }
}
