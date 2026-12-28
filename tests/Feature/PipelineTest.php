<?php

namespace Tests\Feature;

use App\Archive;
use App\Livewire\Console;
use App\Livewire\Pipeline;
use App\LogParser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'Project'.$i]);
            DB::table('streams')->insert(['id' => $i, 'project_id' => $i, 'name' => 'Backend', 'digest' => hash('sha256', 'key'.$i)]);
        }
        $this->actingAs(User::factory()->create(['admin' => true]));
    }

    public function test_repack_is_bounded_reversible_and_keeps_source_after_failure(): void
    {
        if (!\App\ArchiveCodec::available()) {
            $this->markTestSkipped('Requires /usr/bin/zstd');
        }
        $this->freezeSecond();
        $ui = Livewire::test(Pipeline::class, ['project'=>1,'storage'=>true])
            ->call('compression','gzip')->assertHasNoErrors();
        foreach (['First','Second'] as $message) {
            $this->withToken('key1')->postJson('/api/v1/events',['message'=>$message,'level'=>'info'])->assertCreated();
            $this->assertSame(0,Archive::compact());
        }
        $ui->call('compression','zstd',true);
        $this->assertSame(0,Archive::repack(1));
        $this->assertCount(2,Archive::breakdown(1));
        $old = DB::table('log_blocks')->where('codec','gzip')->latest('id')->first();
        DB::table('log_blocks')->where('id',$old->id)->update(['checksum'=>'invalid']);
        $this->assertSame(1,Archive::repack());
        $this->assertDatabaseHas('events',['id'=>2,'block_id'=>$old->id]);
        $this->assertDatabaseHas('projects',['id'=>1,'repack'=>false,'repack_failed'=>true]);
        DB::table('log_blocks')->where('id',$old->id)->update(['checksum'=>$old->checksum]);
        $ui->call('compression','zstd',true);
        $this->artisan('logivelle:compact')->assertSuccessful();
        $this->assertSame('zstd',Archive::breakdown(1)->sole()->codec);
        $this->assertSame(0,Archive::verify(10,false)['failed']);
        $ui->call('compression','gzip',true);
        $this->assertSame(0,Archive::repack());
        Archive::collect();
        $this->assertDatabaseMissing('log_blocks',['codec'=>'zstd']);
        $this->assertSame(0,Archive::verify(10,false)['failed']);
        $this->actingAs(User::factory()->create());
        $ui->call('compression','zstd',true)->assertForbidden();
    }

    public function test_decoder_rejects_oversized_concatenated_frames(): void
    {
        if (!\App\ArchiveCodec::available()) {
            $this->markTestSkipped('Requires /usr/bin/zstd');
        }
        $frame = \App\ArchiveCodec::encode(str_repeat('x',1048576),'zstd');
        for ($i = 0; $i < 3; $i++) {
            try {
                \App\ArchiveCodec::decode(str_repeat($frame, 12), 'zstd');
                $this->fail('Oversized output accepted');
            } catch (\RuntimeException $error) {
                $this->assertSame('Archive exceeds size limit', $error->getMessage());
            }
            gc_collect_cycles();
            $this->assertSame(1048576, strlen(\App\ArchiveCodec::decode($frame, 'zstd')));
        }
    }

    public function test_indexed_http_filter_preserves_scope_and_archived_payload_sizes(): void
    {
        $this->freezeSecond();
        foreach (\App\Operations::LEVELS as $n => $level) {
            $this->withToken('key1')->postJson('/api/v1/events', [
                'message' => 'Échec '.str_repeat('à', $n), 'level' => $level, 'http_status' => 503,
            ])->assertCreated();
        }
        $this->withToken('key1')->postJson('/api/v1/events', ['message'=>'Other','level'=>'info'])->assertCreated();
        $this->withToken('key2')->postJson('/api/v1/events', ['message'=>'Private','level'=>'error','http_status'=>503])->assertCreated();
        $before = DB::table('events')->pluck('payload','id');
        $this->assertSame(0, Archive::compact());
        foreach (DB::table('events as e')->join('issues as i','i.id','e.issue_id')->get(['e.*','i.stream_id']) as $row) {
            $this->assertSame(strlen($before[$row->id]), (int)$row->json_bytes);
            $this->assertSame($before[$row->id], Archive::payload($row));
        }
        Livewire::test(Console::class, ['project'=>1])
            ->set('httpCode','503')->assertViewHas('stats',fn($s)=>$s->total===8)->assertDontSee('Private')
            ->set('httpCode','')->set('search','http_status:503 AND message~Échec')->assertViewHas('stats',fn($s)=>$s->total===8)
            ->set('search','-status:503')->assertViewHas('stats',fn($s)=>$s->total===1)
            ->set('search','status:503 OR message~Other')->assertViewHas('stats',fn($s)=>$s->total===9);
    }

    public function test_native_rules_keep_masked_source_and_separate_text_usage(): void
    {
        Livewire::test(Pipeline::class, ['project'=>1])
            ->set('parser','laravel')->call('assign')
            ->set('native', ['ip'=>'context.ip','user'=>'context.email','category'=>'context.reason',
                'masks'=>['context.email'],'conditions'=>[['path'=>'context.reason','equals'=>'denied','level'=>'warning']]])
            ->call('saveNative')->assertHasNoErrors();
        $this->withToken('key1')->postJson('/api/v1/events', ['level'=>'info','message'=>'Login',
            'context'=>['ip'=>'192.0.2.4','email'=>'hidden@example.test','reason'=>'denied']])->assertSuccessful();
        $row = DB::table('events')->first();
        $this->assertSame('native',$row->parse_state);
        $this->assertSame('warning',$row->level);
        $this->assertSame('info',$row->original_level);
        $this->assertNull($row->field_user);
        $this->assertSame('denied',$row->field_category);
        $this->assertStringNotContainsString('hidden@example.test',$row->payload);
        $this->assertEquals(1,Archive::stats(1)->native_count);
        Livewire::test(Pipeline::class,['project'=>1])->assertSee('Text parser unused');
        $this->logs('[2026-03-15 14:32:18] production.INFO: Another message')->assertSuccessful();
        Livewire::test(Pipeline::class,['project'=>1])->assertSee('Mixed');
        Livewire::test(Console::class,['project'=>1])->set('detail',$row->id)->assertSee('192.0.2.4')
            ->call('filterField','ip','192.0.2.4')->assertSet('detail',null)->assertSee('Login')->assertDontSee('Another message');
        Livewire::test(Pipeline::class,['project'=>1])->set('native.ip','context.*')->call('saveNative')->assertHasErrors('native.ip');
        Livewire::test(Pipeline::class,['project'=>1])->set('stream',2)->call('saveNative')->assertForbidden();
    }

    private function logs($text, $type = 'text/plain', $path = 'logs')
    {
        return $this->call('POST', '/api/v1/'.$path, [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer key1', 'CONTENT_TYPE' => $type], $text);
    }

    public function test_built_in_formats_require_no_saved_parser(): void
    {
        $ui = Livewire::test(Pipeline::class, ['project' => 1]);
        foreach (LogParser::formats() as $format) {
            $ui->set('parser', $format)->call('assign')->assertHasNoErrors();
            $this->assertDatabaseHas('streams', ['id'=>1,'preset'=>$format,'parser_id'=>null]);
        }
        $ui->set('parser','laravel')->call('assign');
        $this->logs('[2026-03-15 14:32:18] production.ERROR: Failed')->assertCreated();
        $this->assertDatabaseHas('events',['message'=>'Failed','level'=>'error']);
        $this->assertDatabaseCount('parsers', 0);
        $ui->set('parser','auto')->call('assign');
        $this->logs("2026-12-20T15:28:39+0100 vm-docker-03 sshd[1637807]: Accepted publickey\nOther text")->assertCreated();
        $this->assertDatabaseHas('events',['message'=>'Accepted publickey','parse_state'=>'matched']);
        $this->assertDatabaseHas('events',['message'=>'Other text','parse_state'=>'unmatched']);
        $ui->call('examples')->assertSee('sshd[1637807]');
        $ui->set('stream',2)->call('examples')->assertForbidden();
    }

    public function test_preview_keeps_valid_rows_next_to_failures(): void
    {
        $data = \App\ParserPreview::inspect("[2026-03-15 14:32:18] production.ERROR: Failed\nother", ['kind'=>'laravel']);
        $this->assertSame(['Matched'=>1,'Failed'=>1], $data['counts']);
        $this->assertContains(['level','ERROR'],$data['rows'][0]['parts']);
        $this->assertSame(['laravel',65,'monolog'],$data['suggestion']);
    }

    public function test_time_range_applies_to_both_rows_and_metrics(): void
    {
        $this->logs('previous')->assertCreated();
        $this->travel(2)->hours();
        $this->logs('current')->assertCreated();
        $ui = Livewire::test(Console::class, ['project'=>1])->call('period','15m')
            ->assertViewHas('stats',fn($s)=>$s->total===1)->assertSee('current')->assertDontSee('previous');
        $ui->call('period','custom',now()->subHours(3)->format('Y-m-d\TH:i:s'),now()->subHour()->format('Y-m-d\TH:i:s'))
            ->assertSee('previous')->assertViewHas('stats',fn($s)=>$s->total===1);
        $ui->call('period','custom','bad','dates')->assertHasErrors();
        $ui->call('clearFilters')->assertViewHas('stats',fn($s)=>$s->total===2);
    }

    public function test_raw_source_is_masked_and_survives_archiving(): void
    {
        Livewire::test(Pipeline::class, ['project'=>1])->set('parser','laravel')->call('assign');
        $line = '[2026-03-15 14:32:18] production.ERROR: Failed token=never-show';
        $this->logs(implode("\n", array_fill(0, 50, $line)))->assertCreated();
        $eventId = DB::table('events')->min('id');
        $check = fn () => Livewire::test(Console::class, ['project'=>1])->set('detail',$eventId)
            ->assertSee('log-drawer')->assertSee('production.ERROR: Failed')->assertDontSee('never-show');
        $check();
        Archive::compact();
        $this->assertNotNull(DB::table('events')->where('id',$eventId)->value('block_id'));
        $check();
        $result = LogParser::parse('user|do-not-leak|failure', ['kind'=>'regex','pattern'=>'^user\|(?<password>[^|]+)\|(?<message>.+)$','raw'=>true]);
        $this->assertStringNotContainsString('do-not-leak',json_encode($result));
        $result = LogParser::parse('{"message":"ok","secret":"do-not-leak"}', ['kind'=>'json','raw'=>true]);
        $this->assertStringNotContainsString('do-not-leak',json_encode($result));
    }

    public function test_drawer_keeps_pagination_and_cannot_read_other_projects(): void
    {
        $this->logs(implode("\n",array_fill(0,25,'sample')))->assertCreated();
        $this->withToken('key2')->postJson('/api/v1/events', ['level'=>'info','message'=>'other project log'])->assertCreated();
        $eventId = DB::table('events')->min('id');
        $otherId = DB::table('events')->max('id');
        Livewire::test(Console::class,['project'=>1])->set('search','sample')->call('gotoPage',2)
            ->set('detail',$eventId)->assertSee('log-drawer')->set('detail',null)
            ->assertSet('paginators.page',2)->assertSet('search','sample')
            ->set('detail',$otherId)->assertDontSee('other project log');
        Livewire::test(\App\Livewire\Workspace::class,['project'=>1,'tab'=>'tail'])
            ->set('detail',$otherId)->assertDontSee('other project log')->set('detail',$eventId)->assertSee('log-drawer');
    }

    public function test_scoped_multi_stream_integration(): void
    {
        DB::table('streams')->insert(['id'=>3,'project_id'=>1,'name'=>'security','digest'=>hash('sha256','extra')]);
        $ui = Livewire::test(\App\Livewire\Integration::class,['project'=>1,'stream'=>1])
            ->set('additional',['2','3'])->assertSee('LOGIVELLE_KEY_BACKEND')->assertSee('LOGIVELLE_KEY_SECURITY')
            ->assertDontSee('LOGIVELLE_KEY_BACKEND_2')->assertSee('logivelle_stream');
        $this->withToken('extra')->postJson('/api/v1/events',['level'=>'info','message'=>'Logivelle connection test'])->assertCreated();
        $ui->call('$refresh')->assertViewHas('receipts',fn($items)=>$items->keys()->all()===[3]);
    }

    public function test_archive_sweep_detects_damage_and_recovery(): void
    {
        $this->logs('check')->assertCreated();
        Archive::compact();
        $row = DB::table('log_blocks')->first();
        $this->assertSame(['checked'=>1,'failed'=>0], Archive::verify(1));
        $this->assertSame(0, Archive::verify(1)['checked']);
        DB::table('log_blocks')->where('id',$row->id)->update(['checksum'=>str_repeat('0',64)]);
        $this->travel(25)->hours();
        $this->artisan('logivelle:verify-archives --due')->assertFailed();
        $this->assertDatabaseHas('log_blocks',['id'=>$row->id,'check_failed'=>true]);
        DB::table('log_blocks')->where('id',$row->id)->update(['checksum'=>$row->checksum]);
        $this->artisan('logivelle:verify-archives')->assertSuccessful();
        $this->assertDatabaseHas('log_blocks',['id'=>$row->id,'check_failed'=>false]);
    }

    public function test_parser_and_storage()
    {
        $this->get('/1/pipeline')->assertOk()->assertSee(__('JSON before compression'));
        $ui = Livewire::test(Pipeline::class, ['project' => 1])->set('name', 'Backend pattern')->set('definition.kind', 'regex')->set('definition.pattern', '^(?<level>\\w+) (?<message>.+)$')->set('sample', 'WARN delayed')->assertSee('warning')->call('saveParser')->assertHasNoErrors();
        $ui->set('parser', 1)->set('hours', 2)->call('assign')->assertHasNoErrors();
        $this->logs('unmatched')->assertStatus(422);
        $batch = implode("\n", array_fill(0, 50, 'ERROR A failure token=hidden'));
        $this->logs($batch)->assertCreated()->assertJson(['accepted' => 50]);
        $this->assertDatabaseCount('events', 50);
        $this->assertDatabaseCount('issues', 1);
        $this->assertSame(0, Archive::compact());
        $stats = Archive::stats(1);
        $this->assertSame(strlen($batch), (int) $stats->input);
        $this->assertGreaterThan(0, $stats->compressed);
        $this->assertLessThan($stats->packed, $stats->compressed);
        $this->assertSame('', DB::table('events')->value('payload'));
        Livewire::test(Console::class, ['project' => 1])->set('detail', 1)->assertSee('masqué')->assertDontSee('token=hidden');
        $this->travel(3)->hours();
        $this->artisan('logivelle:prune')->assertSuccessful();
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('log_blocks', 0);
    }

    public function test_paths_and_retry()
    {
        $root = sys_get_temp_dir().'/logs-'.bin2hex(random_bytes(6));
        mkdir($root.'/team', 0700, true);
        config(['archives.root' => $root]);
        $ui = Livewire::test(Pipeline::class, ['project' => 1])->set('folder', 'team')->set('destinationName', 'Mounted')->call('destination', '')->assertHasNoErrors();
        $this->logs('hello')->assertCreated();
        config(['archives.root' => $root.'/offline']);
        $this->assertGreaterThan(0, Archive::compact());
        $this->assertStringContainsString('hello', DB::table('events')->value('payload'));
        config(['archives.root' => $root]);
        $this->assertSame(0, Archive::compact());
        $block = DB::table('log_blocks')->first();
        $this->assertFileExists($root.'/team/'.$block->path);
        $ui->set('target', null)->call('activate');
        Livewire::test(Console::class, ['project' => 1])->set('detail', 1)->assertSee('hello')->call('purge');
        $this->assertFileDoesNotExist($root.'/team/'.$block->path);
    }

    public function test_isolation()
    {
        $owner = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $owner->id, 'role' => 'admin']);
        Livewire::test(Pipeline::class, ['project' => 2])->set('name', 'private')->call('saveParser');
        $this->actingAs($owner)->get('/2/pipeline')->assertForbidden();
        Livewire::test(Pipeline::class, ['project' => 1])->set('parser', 1)->call('assign')->assertForbidden();
        Livewire::test(Pipeline::class, ['project' => 1])->set('stream', 2)->call('assign')->assertForbidden();
        Livewire::test(Pipeline::class, ['project' => 1])->call('destination', '')->assertForbidden();
        Livewire::test(Pipeline::class, ['project' => 1])->call('activate')->assertForbidden();
        $this->get('/admin/storage/1')->assertForbidden();
        DB::table('members')->update(['role' => 'reader']);
        Livewire::test(Pipeline::class, ['project' => 1])->call('saveParser')->assertForbidden();
    }

    public function test_formats()
    {
        $this->logs('{"message":"ok","level":"debug"}', 'application/x-ndjson', 'logs/ndjson')->assertCreated();
        $this->withToken('key1')->postJson('/api/v1/logs/batch', ['logs' => ['one', 'two']])->assertCreated();
        $this->assertDatabaseCount('events', 3);
        $this->logs("valid\n\ninvalid")->assertUnprocessable();
        $this->assertDatabaseCount('events', 3);
        $this->assertSame('error', LogParser::parse('[2026-03-15 14:32:18] production.ERROR: failed', ['kind' => 'laravel'])['level']);
        $this->assertNull(LogParser::parse('ping', ['kind' => 'text', 'exclude' => '^ping']));
        Livewire::test(Pipeline::class, ['project' => 1])->set('name', 'bad')->set('definition.kind', 'regex')->set('definition.pattern', '(?<message>[')->call('saveParser')->assertHasErrors('parser');
    }

    public function test_deletion_is_scoped_and_admin_only()
    {
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->logs('archived')->assertCreated();
        Archive::compact();
        DB::table('streams')->insert(['id' => 3, 'project_id' => 1, 'name' => 'Keep']);
        $admin = auth()->user();
        $user = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'developer']);
        $this->actingAs($user);
        $console = fn () => Livewire::test(Console::class, ['project' => 1]);
        $console()->call('deleteStream', 1, 'Backend')->assertForbidden();
        DB::table('members')->update(['role' => 'admin']);
        $this->delete('/admin/applications/1', ['confirmation' => 'Project1'])->assertForbidden();
        $console()->call('deleteStream', 2, 'Backend')->assertNotFound();
        $console()->call('deleteStream', 1, 'Wrong')->assertStatus(422);
        $this->assertDatabaseCount('events', 1);
        $console()->call('deleteStream', 1, 'Backend')->assertOk();
        $this->assertDatabaseMissing('streams', ['id' => 1]);
        $this->assertDatabaseHas('streams', ['id' => 3]);
        $this->assertDatabaseCount('log_blocks', 0);
        $this->logs('again')->assertUnauthorized();
        $this->actingAs($admin)->delete('/admin/applications/1', ['confirmation' => 'Wrong'])->assertUnprocessable();
        $this->delete('/admin/applications/1', ['confirmation' => 'Project1'])->assertRedirect('/admin/applications');
        $this->assertDatabaseMissing('projects', ['id' => 1]);
        $this->assertDatabaseMissing('streams', ['id' => 3]);
        $this->assertDatabaseHas('streams', ['id' => 2]);
        $this->assertDatabaseHas('security_events', ['action' => 'application.deletion_requested']);
    }

    public function test_application_deletion_retries_remote_cleanup()
    {
        $dir = sys_get_temp_dir().'/lv-'.bin2hex(random_bytes(6));
        mkdir($dir.'/mount', 0700, true);
        touch($dir.'/mount/.logivelle-volume');
        config(['archives.root' => $dir]);
        Livewire::test(Pipeline::class, ['project' => 1])->set('hours', 1)->call('assign')->set('driver', 'nfs')->set('folder', 'mount')->set('destinationName', 'NFS')->call('destination', '')->assertHasNoErrors();
        $this->logs('archived')->assertCreated();
        $this->assertSame(0, Archive::compact());
        $path = $dir.'/mount/'.DB::table('log_blocks')->value('path');
        $this->assertFileExists($path);
        rename($dir.'/mount/.logivelle-volume', $dir.'/mount/away');
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/admin/applications/1', ['confirmation' => 'Project1'])->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => 1, 'deleting' => true]);
        $this->assertDatabaseHas('streams', ['id' => 1, 'digest' => null]);
        $this->assertDatabaseCount('events', 0);
        $this->assertSame(1, Archive::stats(1)->orphaned);
        rename($dir.'/mount/away', $dir.'/mount/.logivelle-volume');
        $this->assertSame(0, Archive::prune());
        $this->assertDatabaseMissing('projects', ['id' => 1]);
        $this->assertFileDoesNotExist($path);
    }

    public function test_mount_loss_during_expiry_preserves_cleanup_record()
    {
        $dir = sys_get_temp_dir().'/lv-'.bin2hex(random_bytes(6));
        mkdir($dir.'/mount', 0700, true);
        touch($dir.'/mount/.logivelle-volume');
        config(['archives.root' => $dir]);
        Livewire::test(Pipeline::class, ['project' => 1])->set('hours', 1)->call('assign')->set('driver', 'nfs')->set('folder', 'mount')->set('destinationName', 'NFS')->call('destination', '')->assertHasNoErrors();
        $this->logs('archived')->assertCreated();
        $this->assertSame(0, Archive::compact());
        $path = $dir.'/mount/'.DB::table('log_blocks')->value('path');
        $this->assertFileExists($path);
        rename($dir.'/mount/.logivelle-volume', $dir.'/mount/away');
        $this->travel(2)->hours();
        $this->assertSame(1, Archive::prune());
        $this->assertDatabaseCount('events', 0);
        $this->assertSame(1, Archive::stats(1)->orphaned);
        rename($dir.'/mount/away', $dir.'/mount/.logivelle-volume');
        $this->assertSame(0, Archive::collect());
        $this->assertFileDoesNotExist($path);
    }

    public function test_reuse_versions_and_search()
    {
        DB::table('streams')->insert(['id'=>3,'project_id' => 1, 'name' => 'worker', 'digest' => hash('sha256', 'key3')]);
        $ui = Livewire::test(Pipeline::class, ['project' => 1])->set('name', 'shared')->set('definition.kind', 'json')->set('definition.message_path', 'data.msg')->set('definition.level_path', 'data.lvl')->call('saveParser')->assertHasNoErrors();
        $parserId = DB::table('parsers')->value('id');
        $ui->set('parser', $parserId)->call('assign')->set('stream', 3)->set('parser', $parserId)->call('assign')->call('edit', $parserId)->set('definition.mask', 'private')->call('saveParser')->assertHasNoErrors();
        $this->assertDatabaseCount('parser_versions', 2);
        $this->assertSame(2, DB::table('streams')->where('parser_id', $parserId)->count());
        $this->logs('{"data":{"msg":"private example","lvl":"WARN"}}')->assertCreated();
        $this->assertSame(0,Archive::compact());
        $this->assertDatabaseHas('events',['message' => '', 'level' => 'warning']);
        Livewire::test(Console::class,['project' => 1])->set('search','example')->assertSee('[redacted] example')->set('detail',DB::table('events')->value('id'))->assertSee('[redacted] example');
        $ui->call('edit',$parserId,DB::table('parser_versions')->min('id'))->assertSet('definition.mask','');
    }

    public function test_integration_adapts_to_hybrid_and_agent_only_streams(): void
    {
        DB::table('streams')->where('id', 1)->update(['ingest_mode'=>'hybrid_strict']);
        DB::table('streams')->insert(['id'=>3,'project_id'=>1,'name'=>'security','digest'=>hash('sha256','extra')]);
        $ui = Livewire::test(\App\Livewire\Integration::class,['project'=>1,'stream'=>1])
            ->assertSee('ML-DSA-65')->assertSee('send.sh')->assertSee('client.crt')
            ->assertViewHas('tests', fn($tests)=>str_contains($tests['curl'],'$LOGIVELLE_KEY'))
            ->set('additional',['2','3'])->assertSee('LOGIVELLE_KEY_SECURITY')
            ->assertViewHas('script',fn($s)=>str_contains($s,'backend) mode=hybrid_strict') && str_contains($s,'security) mode=standard'))
            ->assertViewHas('prompts',fn($prompts)=>count($prompts)===5 && collect($prompts)->every(fn($p)=>str_contains($p,'ML-DSA-65') && str_contains($p,'LOGIVELLE_KEY_BACKEND') && str_contains($p,'LOGIVELLE_KEY_SECURITY')));
        DB::table('streams')->where('id',1)->update(['agents_only'=>true]);
        $ui->call('$refresh')->assertDontSee('LOGIVELLE_KEY_BACKEND')->assertSee('LOGIVELLE_KEY_SECURITY')->assertDontSee('send.sh')->assertSee('logivelle_stream')
            ->set('additional',[])->assertDontSee('LOGIVELLE_KEY')->assertDontSee('logivelle.mjs')->assertSee('Logivelle Agent');
    }

    public function test_create_configure_and_connect_stream(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('streams','id'), 2)");
        }
        $ui = Livewire::test(Console::class, ['project'=>1])->call('openStream')
            ->set('stream','audit')->set('format','laravel')->set('inputMode','api')
            ->set('retention',72)->set('ingestMode','signed')->call('saveStream')->assertHasErrors('directKey');
        $this->assertDatabaseCount('streams', 2);
        $ui->set('directKey', str_repeat('a',64))->call('saveStream')->assertHasNoErrors();
        $stream = DB::table('streams')->where('project_id', 1)->where('name', 'audit')->sole()->id;
        $ui->assertRedirect('/1/integrations/'.$stream);
        $this->assertDatabaseHas('streams',['id'=>$stream,'api_only'=>true,'preset'=>'laravel','retention_hours'=>72,'ingest_mode'=>'signed']);
        Livewire::test(\App\Livewire\Integration::class, ['project'=>1,'stream'=>$stream])
            ->call('firstKey')->assertDispatched('key-created')->call('firstKey')->assertNotDispatched('key-created');
        Livewire::test(Console::class, ['project'=>1])->call('openStream',$stream)->assertSet('format','laravel')
            ->set('inputMode','agent')->set('retention',null)->call('saveStream')->assertHasNoErrors();
        $this->assertDatabaseHas('streams',['id'=>$stream,'agents_only'=>true,'api_only'=>false,'digest'=>null,'retention_hours'=>null]);
        Livewire::test(Console::class, ['project'=>1])->call('openStream',2)->assertNotFound();
    }

    public function test_stream_source_restrictions_and_access(): void
    {
        DB::table('agents')->insert(['name'=>'demo','digest'=>hash('sha256','agent')]);
        DB::table('agent_routes')->insert(['agent_id'=>1,'stream_id'=>1,'source'=>'demo']);
        Livewire::test(Console::class, ['project'=>1])->call('openStream',1)->set('inputMode','api')
            ->call('saveStream')->assertHasErrors('inputMode');
        DB::table('streams')->where('id',1)->update(['api_only'=>true]);
        $this->withToken('agent')->postJson('/api/v1/agents/1/logs/batch',['logs'=>['test']])->assertForbidden();
        $this->withToken('key1')->postJson('/api/v1/events',['message'=>'allowed','level'=>'info'])->assertCreated();
        $user = User::factory()->create();
        DB::table('members')->insert(['user_id'=>$user->id,'project_id'=>1,'role'=>'reader']);
        $this->actingAs($user);
        Livewire::test(Console::class, ['project'=>1])->call('openStream',1)->assertForbidden();
        Livewire::test(\App\Livewire\Integration::class, ['project'=>1,'stream'=>1])->call('firstKey')->assertForbidden();
    }

    public function test_unfinished_regex_is_guided_until_save(): void
    {
        $ui = Livewire::test(Pipeline::class, ['project' => 1])
            ->set('name', 'CrowdSec')
            ->set('definition.kind', 'regex')
            ->set('sample', 'time="2026-12-27T17:50:39Z" level=info msg="Request" module=lapi')
            ->assertDontSee(__('Add a named message capture.'))
            ->set('definition.pattern', '^time="(?<timestamp>.+?)".+$')
            ->assertSee(__('Map the message to see the preview. You can add other fields first.'))
            ->call('saveParser')->assertHasErrors('parser');
        $this->assertDatabaseCount('parsers', 0);
    }

    public function test_editor_uses_its_own_stream_for_search_testing_and_assignment(): void
    {
        DB::table('streams')->insert(['id'=>3,'project_id'=>1,'name'=>'Jobs','digest'=>hash('sha256','jobs'),'retention_hours'=>48]);
        DB::table('issues')->insert(['id'=>11,'stream_id'=>3,'fingerprint'=>hash('sha256','jobs')]);
        foreach (range(1,101) as $i) {
            DB::table('events')->insert(['issue_id'=>11,'parse_state'=>'matched','level'=>'info','message'=>'job-'.$i,
                'received'=>now(),'environment'=>'prod','payload'=>json_encode(['context'=>['_raw'=>'INFO job-'.$i]])]);
        }
        $ui = Livewire::test(Pipeline::class,['project'=>1])->set('source',3)->assertSet('stream',1)
            ->assertSee('job-101')->call('browse',1)->assertSee('job-91')
            ->set('search','job-101')->assertSet('page',1)->assertDontSee('job-99')
            ->set('severity','error')->assertDontSee('job-101')->set('severity','')
            ->set('definition.kind','regex')->set('definition.pattern','^INFO (?<message>.+)$')
            ->call('examples',101)->assertSet('sample','INFO job-101')
            ->call('testSource')->assertSet('trial.matched',100)->assertSet('trial.total',100)
            ->set('name','Jobs parser')->call('saveParser',true)->assertHasNoErrors();
        $this->assertDatabaseHas('streams',['id'=>3,'retention_hours'=>48,'parser_id'=>$ui->get('editing'),'preset'=>null]);
        $this->assertDatabaseHas('streams',['id'=>1,'parser_id'=>null]);
        $ui->set('source',2)->assertForbidden();
    }
}
