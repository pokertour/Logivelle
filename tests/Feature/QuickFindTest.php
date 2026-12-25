<?php

namespace Tests\Feature;

use App\Livewire\Console;
use App\Livewire\QuickFind;
use App\Livewire\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class QuickFindTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_links_and_personal_dashboard(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);
        DB::table('projects')->insert([['id' => 1, 'name' => 'Visible'], ['id' => 2, 'name' => 'Forbidden']]);
        DB::table('members')->insert(['project_id' => 1, 'user_id' => $user->id, 'role' => 'reader']);
        $this->get('/')->assertOk()->assertSee('Ctrl K');
        Livewire::test(QuickFind::class)->set('opened', true)->assertSee('Visible')->assertDontSee('Forbidden')->assertDontSee('/admin/fleet')
            ->call('pin', '/1')->assertSee('aria-pressed="true"', false)->call('pin', '/2')->assertForbidden();
        $view = Livewire::test(Console::class)->set('viewName', 'My board')->call('saveView')->call('setHomeView')->get('viewId');
        $this->assertSame($view, $user->fresh()->home_view);
        session()->put('personal_start', $view);
        Livewire::test(Console::class)->assertSet('viewName', 'My board');
        Livewire::test(QuickFind::class)->set('term', 'level:error')->call('searchLogs')->assertRedirect('/');
        Livewire::test(Workspace::class, ['project' => 1, 'tab' => 'tail'])->call('refreshTail')->call('refreshTail')->assertOk();
        DB::table('members')->delete();
        Livewire::test(QuickFind::class)->set('opened', true)->assertDontSee('Visible');
    }
}
