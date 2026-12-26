<?php

namespace Tests\Feature;

use App\Investigation;
use App\Livewire\PrivacyPanel;
use App\Models\User;
use App\NativeRules;
use App\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['admin' => true]));
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project '.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Stream', 'digest' => hash('sha256', 'key'.$i), 'native_rules' => json_encode(['ip' => 'context.ip', 'user' => 'context.uid'] + NativeRules::EMPTY_RULES)]);
        }
    }

    public function test_inheritance_indexes_and_history(): void
    {
        $payload = ['message' => 'Login failed from 192.0.2.1', 'level' => 'warning', 'context' => ['uid' => 'alex', 'ip' => '192.0.2.1', 'note' => '[2001:db8::1] alex@example.org', 'phone' => '555-1234']];
        $this->withToken('key1')->postJson('/api/v1/events', $payload)->assertCreated();
        $this->get('/admin/privacy')->assertOk();
        $this->get('/1/privacy')->assertOk();
        Livewire::test(PrivacyPanel::class)->call('profile', 'private')->set('locked', ['ip'])->call('save')->assertHasNoErrors();
        Livewire::test(PrivacyPanel::class, ['project' => 1])->set('stream', 1)->set('policy.ip', 'Original')->set('policy.rules', 'Enabled')->set('policy.paths', 'context.phone')->call('save')->assertHasNoErrors();
        foreach ([1, 2] as $i) {
            $this->withToken('key'.$i)->postJson('/api/v1/events', $payload)->assertCreated();
        }
        $rows = DB::table('events')->orderBy('id')->get();
        $this->assertSame('192.0.2.1', $rows[0]->field_ip);
        $this->assertStringStartsWith('ip_', $rows[1]->field_ip);
        $this->assertNotSame($rows[1]->field_ip, $rows[2]->field_ip);
        foreach (['192.0.2.1', 'alex', '2001:db8', 'example.org', '555-1234'] as $value) {
            $this->assertStringNotContainsString($value, json_encode($rows[1]));
        }
        $this->assertStringNotContainsString('192.0.2.1', (string) DB::table('issues')->where('id', $rows[1]->issue_id)->value('summary'));
        $this->assertSame($rows[1]->field_ip, Investigation::report(1)['rows'][0]['ip']);
    }

    public function test_manager_scope_and_reader_denial(): void
    {
        $user = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'admin']);
        $this->actingAs($user);
        $this->get('/admin/privacy')->assertForbidden();
        $this->get('/2/privacy')->assertForbidden();
        $this->get('/2/investigation')->assertForbidden();
        Livewire::test(PrivacyPanel::class, ['project' => 1])->set('stream', 2)->assertForbidden();
        Livewire::test(PrivacyPanel::class, ['project' => 1])->set('policy.ip', 'Masked')->call('save')->assertHasNoErrors();
        DB::table('members')->update(['role' => 'reader']);
        $this->get('/1/privacy')->assertForbidden();
        Livewire::test(\App\Livewire\Investigation::class, ['project' => 1])->set('indicator', 'FR')->set('kind', 'country')->call('add')->assertForbidden();
    }

    public function test_rotation_geo_and_raw(): void
    {
        $settings = ['rotation' => 'Monthly'] + Privacy::PRIVATE_PROFILE + Privacy::defaults();
        $first = new Privacy(1, $settings);
        $event = ['context' => ['_raw' => 'test'], 'geo' => ['latitude' => 45, 'country_code' => 'FR', 'city' => 'Paris']];
        $columns = [];
        $first->apply($event, $columns);
        $this->assertSame(['context' => [], 'geo' => ['country_code' => 'FR']], $event);
        $this->travel(32)->days();
        $this->assertNotSame($first->token('ip', '::1'), (new Privacy(1, $settings))->token('ip', '::1'));
    }

    public function test_masks_and_custom_paths_do_not_leave_a_raw_copy(): void
    {
        $privacy = new Privacy(2, ['ip' => 'Masked', 'rules' => 'Enabled', 'paths' => 'context.phone', 'email' => 'Removed'] + Privacy::defaults());
        $event = ['message' => '192.0.2.45 [2001:db8::1] alex@example.org', 'context' => ['_raw' => '5551234', 'phone' => '5551234']];
        $columns = ['field_user' => '5551234'];
        $privacy->apply($event, $columns, ['user' => 'context.phone']);
        $this->assertSame('192.0.2.xxx [2001:0db8:0000::/48] [removed]', $event['message']);
        $this->assertEmpty($event['context']);
        $this->assertEmpty($columns);
    }

    public function test_scan_counts_distinct_paths_in_one_environment(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 13; $i++) {
            $this->withToken('key1')->postJson('/api/v1/events', ['message' => 'Missing', 'level' => 'warning', 'context' => [
                'ip' => '192.0.2.1', 'status' => 404, 'path' => '/page/'.max(2, $i - 1).'?q='.$i,
            ],
                'environment' => $i === 1 ? 'dev' : 'production',
            ])->assertCreated();
            if ($i === 0) {
                DB::table('events')->update(['received' => now()->subMinute()]);
            }
        }
        $this->assertSame(1, Investigation::report(1)['counts']['Possible HTTP scan']);
        $this->assertEmpty(Investigation::report(2)['counts']);
        $this->get('/1/investigation')->assertOk();
    }

    public function test_security_signals(): void
    {
        $this->get('/1/investigation')->assertOk();
        Livewire::test(\App\Livewire\Investigation::class, ['project' => 1])->set('indicator', '192.0.2.1')->call('add');
        for ($i = 0; $i < 7; $i++) {
            $this->withToken('key1')->postJson('/api/v1/events', ['message' => $i < 5 ? 'Login failed' : 'Login successful', 'level' => 'info', 'context' => ['ip' => $i === 6 ? '192.0.2.2' : '192.0.2.1', 'uid' => 'alex']])->assertCreated();
            DB::table('events')->where('id', DB::table('events')->max('id'))->update(['received' => now()->subMinutes(7 - $i), 'facets' => json_encode(['geo.latitude' => 45, 'geo.longitude' => $i === 6 ? 80 : 0])]);
        }
        $r = Investigation::report(1);
        $this->assertSame(1, $r['counts']['Possible brute force']);
        $this->assertSame(1, $r['counts']['Impossible travel']);
        $this->assertSame(1, $r['counts']['Success after failures']);
        $this->assertSame(6, $r['counts']['Watchlist match']);
        $this->assertEmpty(Investigation::report(2)['rows']);
        Investigation::notify(1);
        Investigation::notify(1);
        $this->assertSame(4,DB::table('notices')->count());
    }
    public function test_local_risk_feed_and_distinct_accounts(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'test-feed');
        try {
            config(['instance.reputation'=>$path]);
            file_put_contents($path, "8.8.8.8,87\n10.0.0.1,99\n1.1.1.1,12\n");
            $this->assertSame(['8.8.8.8'=>87], \App\Reputation::scores());
            foreach (range(1,5) as $i) {
                $this->withToken('key1')->postJson('/api/v1/events', ['message'=>'Login failed','level'=>'info','context'=>['ip'=>'8.8.8.8','uid'=>'demo'.$i]])->assertCreated();
            }
            $counts = Investigation::report(1)['counts'];
            $this->assertSame(5, $counts['High-risk IP']);
            $this->assertSame(1, $counts['Multiple accounts targeted']);
            $this->assertEmpty(Investigation::report(2)['counts']);
            touch($path, time()-90000);
            clearstatcache();
            $this->assertEmpty(\App\Reputation::scores());
        } finally {
            unlink($path);
        }
    }
}
