<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function invite()
    {
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        $this->get('/admin')->assertOk()->assertSee('admin/invitations');
        $this->post('/admin/invitations', ['email' => 'Invite@example.org'])->assertSessionHas('invitation');
        $this->assertDatabaseMissing('users', ['email' => 'invite@example.org']);

        return decrypt(session('invitation'));
    }

    public function test_invitee_sets_password_once_without_granting_roles()
    {
        $url = $this->invite();
        $this->get('/admin')->assertSee($url);
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('invite@example.org');
        $fields = ['name' => 'Alex', 'email' => 'someone@example.org', 'admin' => true, 'password' => 'twelve-letters'];
        $this->post($url, $fields)->assertSessionHasErrors('password');
        $this->post($url, $fields + ['password_confirmation' => $fields['password']])->assertRedirect('/login');
        $user = User::whereEmail('invite@example.org')->firstOrFail();
        $this->assertTrue(Hash::check($fields['password'], $user->password));
        $this->assertFalse((bool) $user->admin);
        $this->assertDatabaseCount('members', 0);
        $this->post($url, $fields + ['password_confirmation' => $fields['password']])->assertGone();
    }

    public function test_reissue_revocation_and_expiry()
    {
        $first = $this->invite();
        $this->post('/admin/invitations', ['email' => 'invite@example.org']);
        $second = decrypt(session('invitation'));
        $this->delete('/admin/invitations/'.DB::table('invitations')->value('id'))->assertRedirect();
        $this->post('/admin/invitations', ['email' => 'invite@example.org']);
        $third = decrypt(session('invitation'));
        auth()->logout();
        $this->get($first)->assertGone();
        $this->get($second)->assertGone();
        $this->travel(49)->hours();
        $this->get($third)->assertGone();
    }

    public function test_profile_is_personal()
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $this->get('/profile')->assertOk()->assertSee('/notifications')->assertDontSee('href="/admin"', false);
        $this->get('/admin')->assertForbidden();
        $this->get('/admin/storage')->assertForbidden();
        $this->post('/admin/invitations', ['email' => 'x@example.org'])->assertForbidden();
        $this->delete('/admin/invitations/1')->assertForbidden();
        $this->assertDatabaseCount('invitations', 0);
    }
}
