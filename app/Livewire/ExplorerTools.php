<?php

namespace App\Livewire;

use App\Explorer;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

trait ExplorerTools
{
    private const FILTERS = ['search', 'mode', 'source', 'level', 'env', 'appFilter', 'status', 'fieldName', 'fieldValue', 'since', 'startAt', 'endAt', 'parseState', 'releaseFilter', 'httpCode'];

    #[Locked]
    public array $cards = [];

    #[Locked]
    public ?int $viewId = null;

    public string $viewName = '';

    public bool $shareView = false;

    public string $dimension = 'level';

    public string $chartType = 'bars';

    private function views()
    {
        $this->access();

        return DB::table('explorer_views')->where('project_id', $this->project)
            ->where(function ($q) {
                $q->where('user_id', auth()->id());
                if ($this->project) {
                    $q->orWhere('shared', true);
                }
            });
    }

    public function saveView(): void
    {
        $this->validate(['viewName' => 'required|string|max:80', 'search' => 'max:500', 'mode' => 'in:events,issues']);
        if (! Explorer::valid($this->search)) {
            $this->reportError('search', __('Invalid query'));

            return;
        }
        if ($this->shareView) {
            $this->manage();
        }
        $data = ['name' => trim($this->viewName), 'shared' => $this->shareView,
            'settings' => json_encode($this->only(self::FILTERS) + ['cards' => $this->cards], JSON_THROW_ON_ERROR)];
        $own = $this->views()->where('user_id', auth()->id())->where('name', $data['name'])->first();
        if ($own && $own->id !== $this->viewId) {
            $this->reportError('viewName', __('Choose another name'));

            return;
        }
        if ($own) {
            $this->views()->where('user_id', auth()->id())->where('id', $own->id)->update($data);
        } else {
            $this->viewId = DB::table('explorer_views')->insertGetId($data + ['user_id' => auth()->id(), 'project_id' => $this->project]);
        }
        $this->dispatch('toast', message: __('Saved'));
    }

    public function openView(int $id): void
    {
        $this->clearFilters();
        $this->reset('cards', 'viewId', 'viewName', 'shareView', 'mode');
        if (! $id) {
            return;
        }
        $view = $this->views()->find($id) ?? abort(404);
        $values = json_decode($view->settings, true, flags: JSON_THROW_ON_ERROR);
        foreach (array_merge(self::FILTERS, ['cards']) as $field) {
            $this->$field = $values[$field];
        }
        $this->viewId = $id;
        $this->viewName = $view->name;
        $this->shareView = (bool) $view->shared && $view->user_id === auth()->id();
    }

    public function deleteView(): void
    {
        abort_unless($this->views()->where('user_id', auth()->id())->where('id', $this->viewId)->delete(), 403);
        $this->openView(0);
    }

    public function addCard(): void
    {
        $this->validate(['dimension' => 'required|string|max:100', 'chartType' => 'in:bars,table,count']);
        try {
            Explorer::column($this->dimension);
        } catch (\InvalidArgumentException) {
            $this->reportError('dimension', __('Invalid field'));

            return;
        }
        if (count($this->cards) >= 8) {
            return;
        }
        $this->cards[] = ['key' => bin2hex(random_bytes(5)), 'field' => $this->dimension, 'type' => $this->chartType, 'wide' => false];
    }

    public function arrange(int $index, string $action, int $target = 0): void
    {
        if (! isset($this->cards[$index])) {
            return;
        }
        if ($action === 'resize') {
            $this->cards[$index]['wide'] = ! $this->cards[$index]['wide'];
        }
        if ($action === 'remove') {
            array_splice($this->cards, $index, 1);
        }
        if ($action === 'move' && isset($this->cards[$target])) {
            $item = array_splice($this->cards, $index, 1);
            array_splice($this->cards, $target, 0, $item);
        }
    }

    private function charts($base): array
    {
        $reports = [];
        foreach ($this->cards as $card) {
            $col = Explorer::column($card['field']);
            $query = (clone $base)->whereRaw("$col is not null");
            $reports[] = $card['type'] === 'count' ? $query->count() :
                $query->selectRaw("$col as label, count(*) as hits")->groupByRaw($col)
                    ->orderByDesc('hits')->orderBy('label')->limit(8)->get();
        }

        return $reports;
    }
}
