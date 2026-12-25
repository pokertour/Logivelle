<?php

namespace App\Providers;

use App\Security;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Fortify;
use Laravel\Passport\Passport;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Passport::authorizationView('account.oauth');
        Passport::defaultScopes(['mcp:use']);
        Passport::tokensExpireIn(new \DateInterval('PT1H'));
        Passport::refreshTokensExpireIn(new \DateInterval('P30D'));
        Passport::loadKeysFrom(config('auth.oauth_keys'));
        Livewire::addPersistentMiddleware([RequirePassword::class]);
        Event::listen(TwoFactorAuthenticationChallenged::class, function ($event) {
            if (request()->routeIs('login.store')) {
                session()->put('local_challenge', [$event->user->getAuthIdentifier(), time()]);
            }
        });
        Event::listen(Login::class, function ($event) {
            if ($event->user->home_view && !session()->has('url.intended')) session()->put('personal_start', $event->user->home_view);
            session()->put('session_version', (int) $event->user->session_version);
            session()->put('last_seen', now()->timestamp);
            [$id, $at] = session()->pull('local_challenge', [null, 0]);
            $verified = request()->routeIs('login.store') || (request()->routeIs('two-factor.login.store')
                && $id === $event->user->getAuthIdentifier() && $at >= time() - 300);
            if ($verified && ! auth()->viaRemember()) {
                session()->passwordConfirmed();
            }
            Security::record('login.success', null, $event->user->id);
        });
        Event::listen(Failed::class, function ($event) {
            Security::record('login.failed');
        });
        Fortify::loginView(fn () => view('login', ['providers' => DB::table('providers')->where('enabled', true)->pluck('driver')]));
        Fortify::twoFactorChallengeView(fn () => view('account.challenge'));
        Fortify::confirmPasswordView(fn () => view('account.confirm'));
        RateLimiter::for('two-factor', fn ($r) => Limit::perMinute(5)->by('two-factor:'.(session('login.id') ?? $r->ip())));
    }
}
