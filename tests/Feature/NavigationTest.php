<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_has_keyboard_navigation_and_named_controls(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create())->get('/')
            ->assertOk()->assertSee('class="skip-main"', false)
            ->assertSee('aria-controls="navigation"', false)
            ->assertSee('aria-describedby="chart-help"', false)
            ->assertSee('data-hour="23"', false)
            ->assertSee('@keydown.right.prevent', false)
            ->assertSee('@keydown.space.prevent', false)
            ->assertSee('wire:model="chartType"', false);
    }

    public function test_administration_pages_name_their_section(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['admin' => true]));
        foreach (['health' => 'Santé de l’instance', 'tools' => 'Maintenance', 'fleet' => 'Gestion du parc'] as $path => $label) {
            $this->get('/admin/'.$path)->assertOk()
                ->assertSee('Administration / '.$label)
                ->assertSee('<b>'.$label.'</b>', false);
        }
    }

    public function test_error_pages_are_branded_and_follow_the_browser_language(): void
    {
        $this->get('/missing/page/here', ['Accept-Language' => 'fr-FR,fr;q=0.9'])->assertNotFound()
            ->assertSee('Page introuvable')->assertSee('Retour à Logivelle');
        $this->get('/missing/page/here', ['Accept-Language' => 'de'])->assertNotFound()->assertSee('Page not found');
    }

    public function test_pagination_uses_the_theme_and_the_interface_language(): void
    {
        app()->setLocale('fr');
        $page = new LengthAwarePaginator(range(1, 20), 47, 20, 1);
        $html = view('vendor.livewire.tailwind', ['paginator' => $page, 'elements' => [[1 => '#', 2 => '#', 3 => '#']], 'scrollIntoViewJsSnippet' => ''])->render();
        $this->assertStringContainsString('sur 47', $html);
        $this->assertStringContainsString('class="pager', $html);
    }

    public function test_sidebar_links_to_the_installed_version(): void
    {
        $tag = 'v'.trim(file_get_contents(base_path('VERSION')));
        $this->withoutVite()->actingAs(User::factory()->create())->get('/profile')
            ->assertOk()->assertSee('Logivelle '.$tag)->assertSee('https://github.com/pokertour/Logivelle/releases/tag/'.$tag);
    }

    public function test_internal_links_use_the_navigation_component()
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            if (in_array($view->getRelativePathname(), ['components/link.blade.php', 'emails/notice.blade.php'], true)) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/<a\s+(?![^>]*href="(?:https?:|mailto:|tel:|#))/i', $view->getContents(), $view->getRelativePathname().' must use x-link for internal navigation');
        }
        $this->withoutVite()->actingAs(User::factory()->create())->get('/notifications')->assertOk()->assertSee('href="/notifications" wire:navigate', false)->assertSee('aria-current="page"', false);
    }
}
