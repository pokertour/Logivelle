<?php

namespace Tests\Feature;

use App\Archive;
use App\Instance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]))->withSession(['auth.password_confirmed_at' => time()]);
        foreach ([1, 2] as $id) {
            DB::table('projects')->insert(['id' => $id, 'name' => 'Project'.$id]);
            DB::table('streams')->insert(['project_id' => $id, 'name' => 'API', 'digest' => hash('sha256', 'key'.$id)]);
        }
    }

    public function test_recovery_assistant_selects_an_isolated_destination(): void
    {
        $this->get('/admin/tools')->assertOk()->assertSee('logivelle:restore')->assertSee('restored.sqlite')->assertDontSee('pg_dump');
        foreach (['pgsql'=>'pg_dump', 'mariadb'=>'mariadb-dump'] as $driver=>$command) {
            $guide = \App\RecoveryGuide::commands($driver);
            $this->assertStringContainsString($command, $guide['backup']);
            $this->assertStringContainsString('logivelle_drill', $guide['restore']);
            $this->assertStringContainsString('sha256sum -c', $guide['restore']);
        }
    }

    public function test_failed_check_flashes_an_update_error(): void
    {
        Http::fake(['*' => Http::response([], 403)]);
        $this->from('/admin/tools')->post('/admin/tools', ['action' => 'check'])->assertSessionHasErrors('updates');
    }

    public function test_update_error_is_only_rendered_in_the_toast(): void
    {
        $message = 'Check failed. Verify GitHub access.';
        $errors = (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['updates' => [$message]]));
        session()->put('errors', $errors);
        view()->share('errors', $errors);
        $html = view('panel', ['screen'=>'tools'])->render();
        $this->assertSame(1, substr_count($html, $message));
        $this->assertStringContainsString($message, \Illuminate\Support\Str::after($html, 'class="feedback"'));
    }

    public function test_duplicate_application_emits_an_error_toast(): void
    {
        \Livewire\Livewire::test(\App\Livewire\Account::class)
            ->set('name', 'Project1')->call('create')
            ->assertHasErrors(['name' => 'unique'])
            ->assertDispatched('toast', type: 'error');
    }

    public function test_read_permissions_archive_and_exports()
    {
        foreach ([1, 2] as $id) {
            $this->withToken('key'.$id)->postJson('/api/v1/events', ['message' => 'sample'.$id, 'level' => 'error', 'environment' => '=formula'])->assertCreated();
        }
        Archive::compact();
        $this->get('/1/data')->assertOk();
        foreach (['metadata', 'events', 'incidents'] as $scope) {
            $this->post('/1/data/tokens', compact('scope'))->assertRedirect();
            $key = decrypt(session('read_key'));
            $response = $this->withToken($key)->getJson('/api/v1/read/'.$scope)->assertOk()->assertJsonCount(1, 'data')->assertDontSee('sample2');
            if ($scope === 'events') {
                $response->assertSee('sample1');
            } else {
                $response->assertDontSee('sample1');
            }
            $this->withToken($key)->getJson('/api/v1/read/'.($scope === 'events' ? 'metadata' : 'events'))->assertForbidden();
        }
        $this->post('/1/data/tokens', ['scope' => 'events'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('read_tokens', 4);
        foreach (['json', 'csv', 'ndjson'] as $format) {
            $text = $this->get('/1/data/export/'.$format)->assertOk()->streamedContent();
            $this->assertStringContainsString('sample1', $text);
            $this->assertStringNotContainsString('sample2', $text);
            if ($format === 'csv') {
                $this->assertStringContainsString("'=formula", $text);
            } else {
                json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            }
        }
        $this->delete('/1/data/tokens/3')->assertRedirect();
        $this->withToken($key)->getJson('/api/v1/read/incidents')->assertUnauthorized();
    }

    public function test_lost_membership_blocks_reads()
    {
        $reader = User::factory()->create();
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $reader->id, 'role' => 'reader']);
        $this->actingAs($reader)->post('/1/data/tokens', ['scope' => 'metadata'])->assertRedirect();
        $key = decrypt(session('read_key'));
        $this->get('/admin/tools')->assertForbidden();
        $this->get('/2/data/export/json')->assertForbidden();
        DB::table('members')->delete();
        $this->withToken($key)->getJson('/api/v1/read/metadata')->assertForbidden();
    }

    public function test_admin_settings_widgets_and_removal()
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v5.0.1'])]);
        $this->post('/admin/tools', ['action' => 'check'])->assertRedirect();
        $this->post('/admin/tools', ['action' => 'smtp', 'host' => 'smtp.example.org', 'port' => 587, 'scheme' => 'smtp', 'from' => 'support@example.org', 'username' => 'demo', 'password' => 'secret-check'])->assertRedirect();
        $this->get('/admin/tools')->assertOk()->assertSee('v5.0.1')->assertDontSee('secret-check');
        $this->assertSame('secret-check', Instance::get('smtp')['password']);
        $this->assertStringNotContainsString('secret-check', DB::table('instance_options')->where('name', 'smtp')->value('value'));
        $this->post('/profile/dashboard', ['widgets' => ['events']])->assertRedirect();
        $this->assertDatabaseHas('users', ['dashboard' => '["events"]']);
        $member = User::factory()->create();
        $this->post('/admin/users/'.auth()->id(), ['action' => 'delete', 'confirmation' => auth()->user()->email])->assertForbidden();
        $this->post('/admin/users/'.$member->id, ['action' => 'delete', 'confirmation' => 'wrong'])->assertUnprocessable();
        $this->post('/admin/users/'.$member->id, ['action' => 'delete', 'confirmation' => $member->email])->assertRedirect('/admin');
        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }

    public function test_smtp_encryption_modes(): void
    {
        $input = ['action' => 'smtp', 'host' => 'relay.example.org', 'port' => 25, 'from' => 'support@example.org'];
        foreach (['smtp' => [true, true, false], 'smtps' => [true, true, true], 'plain' => [false, false, false]] as $scheme => [$auto, $required, $implicit]) {
            $this->post('/admin/tools', $input + ['scheme' => $scheme])->assertSessionHasNoErrors();
            $transport = Mail::build(Instance::transport(Instance::get('smtp')))->getSymfonyTransport();
            $this->assertSame($auto, $transport->isAutoTls());
            $this->assertSame($required, $transport->isTlsRequired());
            $this->assertSame($implicit, $transport->getStream()->isTLS());
            $this->get('/admin/tools')->assertOk()->assertSee('<option value="plain" '.($scheme === 'plain' ? 'selected' : ''), false);
        }
        $this->post('/admin/tools', $input + ['scheme' => 'none'])->assertSessionHasErrors('scheme');
        $this->assertSame('plain', Instance::get('smtp')['scheme']);
    }

    public function test_upgrade_only_removes_the_activation_setting(): void
    {
        Instance::put('license', ['token' => 'old']);
        Instance::put('smtp', ['host' => 'mail.example.org']);
        $migration = require database_path('migrations/2027_01_11_000001_remove_activation_setting.php');
        $migration->up();
        $this->assertSame([], Instance::get('license'));
        $this->assertSame('mail.example.org', Instance::get('smtp')['host']);
    }

    public function test_retired_activation_action_cannot_write_settings(): void
    {
        $this->post('/admin/tools', ['action' => 'license', 'token' => 'old'])->assertSessionHasErrors('action');
        $this->assertDatabaseMissing('instance_options', ['name' => 'license']);
    }

    public function test_livewire_and_api_recheck_application_access(): void
    {
        $member = User::factory()->create();
        DB::table('members')->insert(['user_id'=>$member->id, 'project_id'=>1, 'role'=>'admin']);
        foreach ([1, 2] as $id) {
            $this->withToken('key'.$id)->postJson('/api/v1/events', ['message'=>'unique-message-'.$id, 'level'=>'info'])->assertCreated();
        }
        $this->actingAs($member)->post('/1/data/tokens', ['scope'=>'events'])->assertRedirect();
        $key = decrypt(session('read_key'));
        $this->withToken($key)->getJson('/api/v1/read/events')->assertOk()->assertSee('unique-message-1')->assertDontSee('unique-message-2');
        $page = \Livewire\Livewire::test(\App\Livewire\Console::class, ['project'=>1])
            ->set('detail', 2)->assertDontSee('unique-message-2')
            ->call('rotate', 2)->assertNotDispatched('key-created');
        $this->assertDatabaseHas('streams', ['id'=>2, 'digest'=>hash('sha256', 'key2')]);
        DB::table('members')->where('user_id', $member->id)->delete();
        $page->call('$refresh')->assertForbidden();
        $this->withToken($key)->getJson('/api/v1/read/events')->assertForbidden();
    }
}
