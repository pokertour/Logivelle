<?php

namespace App\Livewire;

use App\Alerts;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

final class QuickFind extends Component
{
    public string $term = '';

    public bool $opened = false;

    public static function views()
    {
        $projects = Alerts::projects(auth()->user())->where('deleting', false)->select('id');

        return DB::table('explorer_views')->where(function ($q) use ($projects) {
            $q->where(fn ($q) => $q->whereNull('project_id')->where('user_id', auth()->id()))
                ->orWhere(fn ($q) => $q->whereIn('project_id', $projects)->where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('shared', true)));
        });
    }

    private function destinations(): array
    {
        $links = ['/' => __('Overview'), '/inbox' => __('Inbox'), '/reports' => __('Reports'), '/profile' => __('My profile'), '/notifications' => __('Notifications'), '/security' => __('Security')];
        if (auth()->user()->admin) {
            foreach (['/admin' => 'Users', '/admin/applications' => 'Applications', '/admin/agents' => 'Agents', '/admin/fleet' => 'Fleet operations', '/admin/storage' => 'Archive storage', '/admin/sso' => 'SSO', '/admin/security' => 'Security', '/admin/privacy' => 'Privacy', '/admin/tickets' => 'Tickets', '/admin/health' => 'Instance health', '/admin/tools' => 'Maintenance', '/admin/portability' => 'Data transfer'] as $path => $title) {
                $links[$path] = __('Administration').' / '.__($title);
            }
        }
        $projects = Alerts::projects(auth()->user())->where('deleting', false)->orderBy('name')->pluck('name', 'id');
        foreach ($projects as $id => $name) {
            $links['/'.$id] = $name;
            foreach (['ops/tail' => 'Live', 'pulse' => 'Pulse', 'intelligence' => 'Intelligence', 'incidents' => 'Incidents', 'insights' => 'Log insights', 'investigation' => 'Security investigation', 'agents' => 'Agents', 'settings' => 'Streams and settings', 'pipeline' => 'Parsing & storage', 'ops/monitors' => 'Monitors & rules', 'ops/volume' => 'Storage volume', 'diagnostics' => 'Ingestion diagnostics'] as $path => $title) {
                $links["/$id/$path"] = $name.' / '.__($title);
            }
        }
        foreach (self::views()->orderBy('name')->get(['id', 'project_id', 'name']) as $view) {
            $links['/'.$view->project_id.'?view='.$view->id] = ($projects[$view->project_id] ?? __('Overview')).' / '.$view->name;
        }

        return $links;
    }

    public function pin(string $path): void
    {
        abort_unless(isset($this->destinations()[$path]), 403);
        $pins = json_decode(auth()->user()->shortcuts ?? '[]', true);
        $pins = in_array($path, $pins, true) ? array_diff($pins, [$path]) : [$path, ...$pins];
        auth()->user()->forceFill(['shortcuts' => json_encode(array_slice(array_values($pins), 0, 12))])->save();
    }

    public function searchLogs(): void
    {
        $this->validate(['term' => 'required|string|max:500']);
        session()->flash('global_search', $this->term);
        $this->redirect('/', navigate: true);
    }

    public function render()
    {
        $pins = json_decode(auth()->user()->shortcuts ?? '[]', true);
        $links = [];
        if ($this->opened) {
            $all = $this->destinations();
            foreach ($pins as $path) {
                if (isset($all[$path])) {
                    $links[$path] = $all[$path];
                }
            }
            $links = array_slice(array_filter($links + $all, fn ($label) => str_contains(mb_strtolower($label), mb_strtolower(trim($this->term)))), 0, 30, true);
        }

        return view('livewire.quick-find',compact('links','pins'));
    }
}
