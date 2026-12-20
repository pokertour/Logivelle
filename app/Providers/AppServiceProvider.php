<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Livewire\Livewire::addPersistentMiddleware([\Illuminate\Auth\Middleware\RequirePassword::class]);
        \Illuminate\Support\Facades\Event::listen(\Laravel\Fortify\Events\TwoFactorAuthenticationChallenged::class, function ($event) {
            if (request()->routeIs('login.store')) {
                session()->put('local_challenge', [$event->user->getAuthIdentifier(), time()]);
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            session()->put('session_version', (int) $event->user->session_version);
            session()->put('last_seen', now()->timestamp);
            [$id, $at] = session()->pull('local_challenge', [null, 0]);
            $verified = request()->routeIs('login.store') || (request()->routeIs('two-factor.login.store')
                && $id === $event->user->getAuthIdentifier() && $at >= time() - 300);
            if ($verified && ! auth()->viaRemember()) {
                session()->passwordConfirmed();
            }
            \App\Security::record('login.success', null, $event->user->id);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($event) {
            \App\Security::record('login.failed');
        });
        Fortify::loginView(fn () => view('login', ['providers' => DB::table('providers')->where('enabled', true)->pluck('driver')]));
        Fortify::twoFactorChallengeView(fn () => view('account.challenge'));
        Fortify::confirmPasswordView(fn () => view('account.confirm'));
        RateLimiter::for('two-factor', fn ($r) => Limit::perMinute(5)->by('two-factor:'.(session('login.id') ?? $r->ip())));
    }
}
