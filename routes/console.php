<?php

use Illuminate\Support\Facades\DB;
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
    $failures = Archive::compact(max(1, (int) $this->option('blocks')));
    return ($failures + Archive::repack()) ? 1 : 0;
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
    $this->info('Verified restored database ready. Switch files only with all writers stopped.');
});

Schedule::call(fn () => \App\Fleet::check())->name('agent-release-check')->hourly()->withoutOverlapping(10);
Schedule::call(function () {
    foreach (\Illuminate\Support\Facades\DB::table('agent_jobs')->where('state','running')->where('updated_at','<',now()->subMinutes(10))->get() as $job) {
        \App\Fleet::finish($job,'timeout');
    }
})->name('agent-job-timeouts')->everyMinute()->withoutOverlapping(5);

Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('ingest_nonces')->where('expires_at','<',now())->delete())->name('ingest-nonces')->everyFiveMinutes();

Artisan::command('logivelle:index-fields {--limit=10000}', function () {
    $failed = $indexed = 0;
    $block = $cache = null;
    DB::table('events as e')->join('issues as i','i.id','=','e.issue_id')
        ->whereNull('e.facets')->select('e.id','e.payload','e.block_id','i.stream_id')
        ->limit(max(1,(int)$this->option('limit')))
        ->chunkById(100,function ($rows) use (&$failed,&$indexed,&$block,&$cache) {
            foreach ($rows as $row) {
                try {
                    if ($row->block_id && $block!==[$row->block_id,$row->stream_id]) {
                        $record=DB::table('log_blocks')->where('stream_id',$row->stream_id)->find($row->block_id);
                        $cache=json_decode(Archive::decoded($record),true,512,JSON_THROW_ON_ERROR);
                        $block=[$row->block_id,$row->stream_id];
                    }
                    $data=json_decode($row->block_id ? $cache[$row->id] : $row->payload,true,512,JSON_THROW_ON_ERROR);
                    $fields=\App\Explorer::facets($data);
                } catch (Throwable) {
                    $failed++;
                    continue;
                }
                $indexed+=DB::table('events')->where('id',$row->id)->whereNull('facets')->update(['facets'=>$fields]);
            }
        },'e.id','id');
    $this->info("Indexed $indexed, failed $failed");
    return $failed ? 1 : 0;
});
Schedule::command('passport:purge --hours=768')->daily();

Schedule::call(fn () => \App\CollectorDiagnostics::check())->name('collector-diagnostics')->everyMinute()->withoutOverlapping(10);

Schedule::call(function () {
    $expired = DB::table('delivery_receipts')->where('created_at', '<', now()->subDays(7));
    $expired->delete();
})->name('prune-delivery-receipts')->hourly()->withoutOverlapping(30);

Artisan::command('logivelle:verify-archives {--limit=20} {--due}', function () {
    $result = Archive::verify((int) $this->option('limit'), $this->option('due'));
    $this->info(json_encode($result));
    return $result['failed'] ? 1 : 0;
});
Schedule::command('logivelle:verify-archives --due')->everyFiveMinutes()->withoutOverlapping(60);

Schedule::call(fn () => \App\CollectorAutomation::run())->name('collector-automation')->everyMinute()->withoutOverlapping(10);

Artisan::command('geo:import {file}',function(){
    \App\Geo::install($this->argument('file'));
    $this->info('GeoLite2 imported');
});
Artisan::command('geo:refresh',function(){
    \App\Geo::refresh();
    \App\Instance::put('geo_pending',[]);
});
Schedule::command('geo:refresh')->everyMinute()->when(fn()=> (now()->isMonday() && now()->format('H:i')==='03:20') || !empty(\App\Instance::get('geo_pending')['requested']))->withoutOverlapping(30)->runInBackground();

Artisan::command('geo:status', function () {
    $ok = true;
    foreach (['City', 'ASN'] as $type) {
        $state = \App\Geo::status($type);
        $this->line(\App\Geo::path($type).' · '.$state['state'].' '.($state['edition'] ?? ''));
        $ok = $ok && isset($state['edition']);
    }
    return $ok ? 0 : 1;
});

Schedule::call(fn () => \App\Insights::scan())->name('log-insights')->everyTenMinutes()->withoutOverlapping(15);

Schedule::call(fn () => \App\Waves::sample())->name('fleet-buffer-history')->everyFiveMinutes()->withoutOverlapping(5);

Schedule::call(fn () => Alerts::escalate())->name('unclaimed-alerts')->everyMinute()->withoutOverlapping(10);
Schedule::call(function () {
    DB::table('alert_history')->where('created_at','<',now()->subDays(30))->delete();
    DB::table('alert_windows')->where('ends','<',now()->subDays(30))->delete();
})->name('alert-cleanup')->daily();

Schedule::call(fn () => \App\Reports::run())->name('activity-reports')->everyMinute()->withoutOverlapping(10);

Artisan::command('logivelle:doctor {--bootstrap : Skip administrator and scheduler checks during installation} {--json}', function () {
    $checks = \App\Readiness::checks(!$this->option('bootstrap'));
    if ($this->option('json')) {
        $this->line(json_encode($checks, JSON_THROW_ON_ERROR));
    } else {
        foreach ($checks as $label=>$ok) {
            $this->line(($ok ? '[OK] ' : '[FAIL] ').$label);
        }
    }

    return in_array(false,$checks,true) ? 1 : 0;
})->purpose('Check production readiness without printing credentials');

Schedule::call(fn () => \App\LogReview::tick())->name("log-replay")->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => \App\DiskTrend::record())->name('disk-trend')->hourly();
