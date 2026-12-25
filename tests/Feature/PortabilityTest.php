<?php

namespace Tests\Feature;

use App\Livewire\Portability;
use App\Models\User;
use App\Operations;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PortabilityTest extends TestCase
{
    use DatabaseMigrations;

    public function test_admin_transfer_and_restore(): void
    {
        $this->withoutVite();
        $dir = sys_get_temp_dir().'/p5-'.bin2hex(random_bytes(6));
        config(['instance.snapshots' => $dir]);
        $this->actingAs(User::factory()->create())->get('/admin/portability')->assertForbidden();
        $this->actingAs(User::factory()->create(['admin' => true]))->get('/admin/portability')->assertOk();
        DB::table('projects')->insert(['id' => 1, 'name' => 'Test']);
        DB::table('streams')->insert(['id' => 1, 'name' => 'Test', 'project_id' => 1, 'digest' => hash('sha256', 'secret')]);
        $ui = Livewire::test(Portability::class)->set('stream', 1)->call('exportSettings')->assertDontSee(hash('sha256', 'secret'));
        $doc = json_decode($ui->get('document'), true);
        $doc['preset'] = 'laravel';
        $ui->set('document', json_encode($doc + ['digest' => 'new']))->call('applySettings')->assertHasErrors();
        $ui->set('document', json_encode($doc))->call('applySettings')->assertHasNoErrors();
        $this->assertDatabaseHas('streams', ['id' => 1, 'preset' => 'laravel', 'digest' => hash('sha256', 'secret')]);
        $ui->call('backup')->assertHasNoErrors();
        $file = glob($dir.'/*.sqlite')[0];
        DB::table('streams')->update(['preset' => 'json']);
        $ui->call('restore', basename($file))->assertHasNoErrors();
        $db = new \PDO('sqlite:'.$ui->get('restored'));
        $this->assertSame('laravel', $db->query('select preset from streams')->fetchColumn());
        $this->assertDatabaseHas('streams', ['id' => 1, 'preset' => 'json']);
        file_put_contents($file, 'bad', FILE_APPEND);
        $ui->call('restore', basename($file))->assertHasErrors('snapshot');
        foreach (glob($dir.'/*') as $path) {
            unlink($path);
        }
        rmdir($dir);
    }

    public function test_otlp_ingestion_and_stream_boundaries(): void
    {
        DB::table('projects')->insert(['id' => 1, 'name' => 'Test']);
        DB::table('streams')->insert(['id' => 1, 'name' => 'Test', 'project_id' => 1, 'digest' => hash('sha256', 'secret')]);
        DB::table('privacy_settings')->insert(['scope' => 'instance', 'settings' => '{"ip":"Removed"}']);
        $url = '/api/otlp/v1/logs';
        $record = ['severityNumber' => 17, 'body' => ['stringValue' => 'Failure 192.0.2.1'], 'traceId' => str_repeat('a', 32), 'attributes' => [['key' => 'http.response.status_code', 'value' => ['intValue' => '503']]]];
        $batch = fn ($records) => ['resourceLogs' => [['resource' => ['attributes' => [['key' => 'service.name', 'value' => ['stringValue' => 'Checkout']]]], 'scopeLogs' => [['logRecords' => $records]]]]];
        $this->postJson($url, $batch([$record]))->assertUnauthorized();
        $this->withToken('secret')->postJson($url, $batch([$record]))->assertOk()->assertContent('{}');
        $this->assertDatabaseHas('events', ['message' => 'Failure [removed]', 'level' => 'error', 'request_id' => str_repeat('a', 32), 'http_status' => 503]);
        $this->assertSame(1, Operations::search(Operations::events(1), 'status:>=500')->count());
        $this->postJson($url, $batch([$record, []]))->assertStatus(422);
        $this->postJson($url, $batch(array_fill(0, 51, $record)))->assertStatus(413);
        DB::table('streams')->update(['agents_only' => true]);
        $this->postJson($url, $batch([$record]))->assertStatus(403);
        $this->assertDatabaseCount('events',1);
    }
}
