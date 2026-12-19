<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_links_use_the_navigation_component()
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            if ($view->getRelativePathname() === 'components/link.blade.php') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/<a\s+(?![^>]*href="(?:https?:|mailto:|tel:|#))/i', $view->getContents(), $view->getRelativePathname().' must use x-link for internal navigation');
        }
        $this->withoutVite()->actingAs(User::factory()->create())->get('/notifications')->assertOk()->assertSee('href="/notifications" wire:navigate', false)->assertSee('aria-current="page"', false);
    }
}
