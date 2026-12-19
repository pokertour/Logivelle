<?php

use App\Alerts;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('logivelle:install', function () {
    $this->call('migrate', ['--force' => true]);
    $this->call('logivelle:user', ['--admin' => true]);
});
Artisan::command('logivelle:user {--admin}', function () {
    $email = strtolower(trim((string) $this->ask('E-mail')));
    $password = $this->secret('Mot de passe (12 caractères minimum)');
    validator(compact('email', 'password'), ['email' => 'required|email|unique:users', 'password' => 'required|string|min:12|max:72'])->validate();
    $user = new User(['name' => $email, 'email' => $email, 'password' => $password]);
    $user->admin = $this->option('admin');
    $user->save();
    $this->info('Compte créé.');
});
Artisan::command('logivelle:prune', function () {
    foreach (DB::table('projects')->get() as $p) {
        $streams = DB::table('streams')->where('project_id', $p->id)->select('id');
        $issues = DB::table('issues')->whereIn('stream_id', $streams);
        $expired = DB::table('events')->whereIn('issue_id', (clone $issues)->select('id'))->where('received', '<', now()->subDays($p->days));
        while (($ids = $expired->limit(500)->pluck('id'))->isNotEmpty()) {
            DB::table('events')->whereIn('id', $ids)->delete();
        }
        $issues->whereNotExists(fn ($q) => $q->from('events')->whereColumn('events.issue_id', 'issues.id'))->delete();
    }
});
Schedule::command('logivelle:prune')->daily()->withoutOverlapping();
Schedule::call(fn () => Alerts::flush())->name('personal-alerts')->everyMinute()->withoutOverlapping(10);
