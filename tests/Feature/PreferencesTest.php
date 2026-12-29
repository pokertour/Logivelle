<?php

namespace Tests\Feature;

use App\Alerts;
use App\Models\User;
use App\Security;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    public function test_language_and_protected_configuration()
    {
        $u = User::factory()->create();
        $this->get('/login')->assertSee('Connexion');
        $this->post('/language/en')->assertRedirect();
        $this->get('/login')->assertSee('Sign in');
        $this->actingAs($u)->post('/language/en');
        $this->assertSame('en', $u->fresh()->locale);
        $this->get('/')->assertSee('Overview');
        $this->get('/security')->assertRedirect('/user/confirm-password');
        $this->get('/user/confirm-password')->assertOk();
        $this->post('/user/confirm-password', ['password' => 'password'])->assertRedirect('/security');
        $this->get('/security')->assertOk()->assertDontSee('Client secret');
        $this->post('/security/github')->assertForbidden();
    }

    public function test_totp_and_recovery()
    {
        $u = User::factory()->create();
        $this->actingAs($u)->withSession(['auth.password_confirmed_at' => time()])->post('/user/two-factor-authentication')->assertRedirect();
        $this->get('/security')->assertOk()->assertSee('QR');
        $u->refresh();
        $code = (new Google2FA)->getCurrentOtp(decrypt($u->two_factor_secret));
        $this->post('/user/confirmed-two-factor-authentication', ['code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue($u->refresh()->hasEnabledTwoFactorAuthentication());
        $backup = $u->recoveryCodes()[0];
        $this->post('/logout');
        $this->post('/login', ['email' => $u->email, 'password' => 'password', 'remember' => '1'])->assertRedirect('/two-factor-challenge')->assertCookieMissing(auth()->guard()->getRecallerName());
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();
        $challenge = $this->post('/two-factor-challenge', ['recovery_code' => $backup])->assertRedirect('/')->assertCookie(auth()->guard()->getRecallerName());
        $this->assertAuthenticatedAs($u);
        $this->assertNotContains($backup, $u->fresh()->recoveryCodes());
        $name = auth()->guard()->getRecallerName();
        $this->flushSession();
        auth()->forgetGuards();
        $this->withCookie($name, $challenge->getCookie($name)->getValue())->get('/profile')
            ->assertOk()->assertSessionMissing('auth.password_confirmed_at');
        $this->assertAuthenticatedAs($u);
        $this->assertTrue(auth()->viaRemember());
    }

    public function test_remembered_browser_survives_idle_dashboard_and_session_loss(): void
    {
        $user = User::factory()->create();
        config(['session.lifetime' => 120]);
        $name = auth()->guard()->getRecallerName();
        $login = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
        $cookie = $login->getCookie($name);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $cookie->getExpiresTime(), 5);
        $this->withCookie($name, $cookie->getValue());
        // Livewire polls keep the session stored but do not count as user activity.
        $this->withSession(['last_seen' => now()->subMinutes(121)->timestamp, 'auth.password_confirmed_at' => time()])
            ->get('/profile')->assertOk()->assertSessionMissing('auth.password_confirmed_at');
        $this->assertAuthenticatedAs($user);
        $this->flushSession();
        auth()->forgetGuards();
        $this->get('/profile')->assertOk()->assertSessionMissing('auth.password_confirmed_at');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(auth()->viaRemember());
    }

    public function test_idle_browser_cannot_use_revoked_or_different_accounts_cookie(): void
    {
        $user = User::factory()->create();
        $name = auth()->guard()->getRecallerName();
        $cookie = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1'])->getCookie($name);
        $this->withCookie($name, $cookie->getValue());
        $this->actingAs(User::factory()->create())->withSession(['last_seen' => 1])->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
        Security::revokeOthers($user->id);
        $this->actingAs($user->fresh())->withSession(['last_seen' => 1])->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_idle_unremembered_device_does_not_revoke_another_device(): void
    {
        $user = User::factory()->create(['remember_token' => 'other-device']);
        $this->actingAs($user)->withSession(['last_seen' => 1])->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame('other-device', $user->fresh()->remember_token);
    }

    public function test_strict_idle_policy_still_forces_login_even_with_a_remember_cookie(): void
    {
        DB::table('security_policy')->update(['idle_minutes' => 5]);
        $user = User::factory()->create();
        $name = auth()->guard()->getRecallerName();
        $cookie = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1'])->getCookie($name);
        $this->withCookie($name, $cookie->getValue())->withSession(['last_seen' => now()->subMinutes(6)->timestamp])->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_persistent_login_is_opt_in_and_revocable()
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $cookie = auth()->guard()->getRecallerName();
        $this->get('/login')->assertSee('name="remember"', false);
        $this->post('/login', $credentials)->assertCookieMissing($cookie);
        $this->post('/logout');
        $this->post('/login', $credentials + ['remember' => '1'])->assertCookie($cookie);
        $this->assertNotNull($user->fresh()->remember_token);
        Security::revokeOthers($user->id);
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_github_requires_link_state_and_second_factor()
    {
        Http::fake(['github.com/login/oauth/access_token' => Http::response(['access_token' => 'mock']), 'api.github.com/user' => Http::response(['id' => 54])]);
        $u = User::factory()->create(['admin' => true]);
        $this->actingAs($u)->withSession(['auth.password_confirmed_at' => time()])->post('/security/github', ['client' => 'client', 'password' => 'secret'])->assertSessionHasNoErrors();
        $this->assertNotEquals('secret', DB::table('providers')->value('secret'));
        $this->post('/identity/github')->assertRedirect();
        $this->get('/sso/github/callback?code=demo&state='.session('sso.state'))->assertRedirect('/security');
        $this->assertDatabaseCount('identities', 1);
        $this->post('/logout');
        $this->post('/sso/github');
        $this->get('/sso/github/callback?code=demo&state=bad')->assertForbidden();
        $this->post('/sso/github');
        $this->get('/sso/github/callback?code=demo&state='.session('sso.state'))->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
        $u->forceFill(['two_factor_secret' => encrypt('example'), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/logout');
        $this->post('/sso/github');
        $this->get('/sso/github/callback?code=demo&state='.session('sso.state'))->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_personal_delivery_checks_membership_and_threshold()
    {
        $u = User::factory()->create();
        DB::table('projects')->insert(['id' => 1, 'name' => 'One']);
        $payload = ['project_id' => 1, 'channel' => 'telegram', 'chat' => '-123', 'password' => '123:abcdefghijklmnopqrstuvwxyz', 'critical' => 1];
        $this->actingAs($u)->post('/notifications', $payload)->assertForbidden();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $u->id, 'role' => 'reader']);
        $this->post('/notifications', $payload)->assertSessionHasNoErrors();
        $this->get('/notifications')->assertOk()->assertDontSee($payload['password']);
        Alerts::queue(1, false);
        $this->assertDatabaseCount('deliveries', 0);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true]), 'ntfy.sh/*' => Http::response([])]);
        $this->post('/notifications', ['project_id' => 1, 'channel' => 'ntfy', 'topic' => 'sample', 'password' => 'tk_dummytest'])->assertSessionHasNoErrors();
        $this->post('/notifications', ['project_id' => 1, 'channel' => 'email'])->assertSessionHasNoErrors();
        Alerts::queue(1, true);
        $this->assertDatabaseCount('deliveries', 3);
        Alerts::flush();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('subscriptions', ['channel' => 'email', 'result' => 'Sent']);
        $this->travel(6)->minutes();
        Alerts::queue(1, true);
        DB::table('members')->delete();
        Alerts::flush();
        Http::assertSentCount(2);
        $this->actingAs(User::factory()->create())->post('/notifications/1/test')->assertNotFound();
    }

    public function test_oidc_discovery_signed_token_and_nonce()
    {
        $issuer = 'https://1.1.1.1';
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key)['rsa'];
        $jwks = ['keys' => [['kid' => 'test', 'alg' => 'RS256', 'kty' => 'RSA', 'e' => JWT::urlsafeB64Encode($details['e']), 'n' => JWT::urlsafeB64Encode($details['n'])]]];
        $token = '';
        Http::fake([
            $issuer.'/.well-known/openid-configuration' => Http::response(compact('issuer') + ['authorization_endpoint' => $issuer.'/auth', 'token_endpoint' => $issuer.'/token', 'jwks_uri' => $issuer.'/keys']),
            $issuer.'/token' => function () use (&$token) {
                return Http::response(['id_token' => $token]);
            },
            $issuer.'/keys' => Http::response($jwks),
        ]);
        $user = User::factory()->create(['admin' => true]);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->post('/security/oidc', ['client' => 'logivelle', 'issuer' => $issuer, 'password' => 'secret'])->assertSessionHasNoErrors();
        $claims = ['sub' => 'abc', 'aud' => 'logivelle', 'iss' => $issuer, 'exp' => time() + 180, 'iat' => time()];
        $this->post('/identity/oidc')->assertRedirectContains('scope=openid&');
        $config = ['client'=>'logivelle','issuer'=>$issuer,'password'=>'secret'];
        $this->post('/security/oidc', $config + ['scopes'=>'bad"scope'])->assertSessionHasErrors('scopes');
        $this->post('/security/oidc', $config + ['scopes'=>'openid profile  groups api:read groups'])->assertSessionHasNoErrors();
        $this->get('/admin/sso')->assertOk()->assertSee('profile groups api:read');
        $this->post('/identity/oidc')->assertRedirectContains('scope=openid+profile+groups+api%3Aread&');
        $token = JWT::encode($claims + ['nonce' => session('sso.nonce')], $key, 'RS256', 'test');
        $this->get('/sso/oidc/callback?code=demo&state='.session('sso.state'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('identities', 1);
        $this->post('/logout');
        $this->post('/sso/oidc');
        $this->get('/sso/oidc/callback?code=demo&state='.session('sso.state'))->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->post('/sso/oidc');
        $token = JWT::encode($claims + ['nonce' => session('sso.nonce')], $key, 'RS256', 'test');
        $this->get('/sso/oidc/callback?code=demo&state='.session('sso.state'))->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}
