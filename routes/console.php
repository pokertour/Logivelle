<?php

use App\Alerts;
use App\Archive;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('logivelle:install', function () {
    $this->call('migrate', ['--force' => true]);
    $this->call('logivelle:user', ['--admin' => true]);
});
Artisan::command('logivelle:user {--admin}', function () {
    $email = strtolower(trim((string) $this->ask('E-mail')));
    $password = $this->secret('Mot de passe ('.\App\Security::policy()->password_min.' caractères minimum)');
    validator(compact('email', 'password'), ['email' => 'required|email|unique:users', 'password' => \App\Security::passwordRules()])->validate();
    $user = new User(['name' => $email, 'email' => $email, 'password' => $password]);
    $user->admin = $this->option('admin');
    $user->save();
    $this->info('Compte créé.');
});
Artisan::command('logivelle:prune', function () {
    return Archive::prune() ? 1 : 0;
});
Artisan::command('logivelle:compact {--blocks=100}', function () {
    return Archive::compact(max(1, (int) $this->option('blocks'))) ? 1 : 0;
});
Schedule::command('logivelle:prune')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('logivelle:compact')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::call(fn () => Alerts::flush())->name('personal-alerts')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('security_events')
    ->where('created_at', '<', now()->subDays(90))->delete())
    ->name('security-history')->daily();

Schedule::call(fn () => \App\Operations::check())->name('monitor-checks')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => \App\Operations::deliver())->name('monitor-delivery')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('deployments')->where('created_at','<',now()->subDays(90))->delete())->name('deployment-history')->daily();

Schedule::call(fn () => \App\Incidents::maintain())->name('incident-maintenance')->everyMinute()->withoutOverlapping(10);

Schedule::call(fn () => cache()->put('scheduler.last', now()->timestamp, 86400))->name('scheduler-heartbeat')->everyMinute();
Schedule::call(function () {
    \Illuminate\Support\Facades\DB::table('notices')->where('created_at', '<', now()->subDays(30))->delete();
    \Illuminate\Support\Facades\DB::table('agent_alerts')->where('read_at','<', now()->subDays(30))->delete();
    \Illuminate\Support\Facades\DB::table('ingest_counts')->where('hour', '<', now()->subDay())->delete();
})->name('observability-cleanup')->hourly();

Schedule::call(fn () => \App\Instance::check())->name('release-check')->dailyAt('04:17')->withoutOverlapping(10);
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('read_tokens')->where('expires_at','<=',now())->delete())->name('expired-read-tokens')->daily();
Artisan::command('logivelle:backup {file}',function(){
    \App\Snapshot::create($this->argument('file'));
    $this->info('Portable SQLite snapshot verified.');
});
Artisan::command('logivelle:restore {backup} {destination}',function(){
    \App\Snapshot::create($this->argument('destination'),$this->argument('backup'));
    $this->info('Verified restored database ready. Switch files only with both services stopped.');
});

Schedule::call(fn () => \App\Fleet::check())->name('agent-release-check')->hourly()->withoutOverlapping(10);
Schedule::call(function () {
    foreach (\Illuminate\Support\Facades\DB::table('agent_jobs')->where('state','running')->where('updated_at','<',now()->subMinutes(10))->get() as $job) {
        \App\Fleet::finish($job,'timeout');
    }
})->name('agent-job-timeouts')->everyMinute()->withoutOverlapping(5);

Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('ingest_nonces')->where('expires_at','<',now())->delete())->name('ingest-nonces')->everyFiveMinutes();
