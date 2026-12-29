<?php

namespace App\Livewire;

use App\Http\Controllers as Pages;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Panel extends Component
{
    use ToastErrors, FleetTools;

    #[Locked]
    public string $screen;

    #[Locked]
    public ?int $resource = null;

    public function mount(string $screen, ?int $resource = null): void
    {
        $this->screen = $screen;
        $this->resource = $resource;
    }

    public function widgets(array $widgets): void
    {
        abort_unless($this->screen === 'profile', 403);
        app(Pages\Preferences::class)->widgets($widgets);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function monitorAlerts(int $id, bool $enabled): void
    {
        abort_unless($this->screen === 'notifications', 403);
        app(Pages\Preferences::class)->setMonitors($id, $enabled);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function unsubscribe(int $id): void
    {
        abort_unless($this->screen === 'notifications', 403);
        app(Pages\Preferences::class)->deleteSubscription($id);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function render()
    {
        // Re-run the same authorized queries on every update. Never hydrate result sets as public state.
        abort_unless(auth()->check(), 403);

        return match ($this->screen) {
            'profile' => view('account.profile'),
            'notifications' => app(Pages\Preferences::class)->notifications(),
            'admin' => app(Pages\Administration::class)->index(),
            'agents' => app(Pages\Agents::class)->index(),
            'project-agents' => app(Pages\AgentControl::class)->index($this->resource),
            'applications' => app(Pages\Directory::class)->applications(),
            'user' => app(Pages\Directory::class)->users($this->resource),
            'center' => app(Pages\SecurityCenter::class)->index(),
            'tools' => app(Pages\Tools::class)->index(),
            'tickets' => app(Pages\Connectors::class)->index(),
            'health' => app(Pages\Observability::class)->health(),
            'diagnostics' => app(Pages\Observability::class)->diagnostics($this->resource),
            'data' => app(Pages\ReadData::class)->index($this->resource),
            'sso' => $this->providers(),
            default => abort(404),
        };
    }

    private function providers()
    {
        abort_unless(auth()->user()->admin, 403);

        return view('account.sso', ['providers' => DB::table('providers')->get(['driver', 'client', 'issuer', 'enabled', 'scopes'])->keyBy('driver')]);
    }
}
