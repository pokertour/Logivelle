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
        Fortify::loginView(fn () => view('login', ['providers' => DB::table('providers')->where('enabled', true)->pluck('driver')]));
        Fortify::twoFactorChallengeView(fn () => view('account.challenge'));
        Fortify::confirmPasswordView(fn () => view('account.confirm'));
        RateLimiter::for('two-factor', fn ($r) => Limit::perMinute(5)->by('two-factor:'.(session('login.id') ?? $r->ip())));
    }
}
