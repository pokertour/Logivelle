<?php

namespace App\Livewire;

use App\Explorer;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;

trait ExplorerTools
{
    private const FILTERS = ['search', 'mode', 'source', 'level', 'env', 'appFilter', 'status', 'fieldName', 'fieldValue', 'since', 'startAt', 'endAt', 'parseState', 'releaseFilter', 'httpCode'];

    public bool $compare = false;

    #[Locked]
    public ?array $beforeTv = null;

    public function nextScreen(): void
    {
        $ids = $this->views()->whereIn('id', DB::table('explorer_favorites')
            ->where('user_id', auth()->id())->select('view_id'))
            ->orderBy('name')->orderBy('id')->pluck('id')->all();
        if (!$ids) {
            $this->stopScreens();
            return;
        }
        $this->beforeTv ??= $this->only(array_merge(self::FILTERS, [
            'cards', 'compare', 'viewId', 'viewName', 'shareView', 'paginators',
        ]));
        $at = array_search($this->viewId, $ids, true);
        $next = $at === false ? 0 : ($at + 1) % count($ids);
        $this->openView($ids[$next]);
    }

    public function stopScreens(): void
    {
        $this->access();
        foreach ($this->beforeTv ?? [] as $field => $value) {
            $this->$field = $value;
        }
        $this->beforeTv = null;
    }

    #[Locked]
    public array $cards = [];

    #[Locked]
    public ?int $viewId = null;

    public string $viewName = '';

    public bool $shareView = false;

    public string $dimension = 'level';

    public string $chartType = 'bars';

    public bool $pinFilters = false;

    public const PRESETS = [
        'Laravel' => ['level', 'release', 'exception.class', 'tags.route'],
        'Docker' => ['stream', 'context._agent.origin', 'level', 'env'],
        'SSH' => ['level', 'stream', 'context.user', 'context.ip'],
        'Nginx' => ['status', 'level', 'context.ip', 'stream'],
        'Apache' => ['status', 'context.ip', 'stream', 'level'],
    ];

    private function historyKey(): string
    {
        return 'explorer.'.auth()->id().'.'.($this->project ?? 'global');
    }

    public function rememberQuery(string $query): void
    {
        $this->access();
        $this->search = trim($query);
        $this->resetPage();
        $this->detail = null;
        if ($this->search !== '' && mb_strlen($query) <= 500 && Explorer::valid($query)) {
            $key = $this->historyKey();
            session()->put($key, array_slice(array_unique([$this->search, ...session($key, [])]), 0, 10));
        }
    }

    public function clearRecent(): void
    {
        $this->access();
        session()->forget($this->historyKey());
    }

    public function setHomeView():void
    {
        $id=$this->views()->find($this->viewId)?->id??abort(404);
        $user=auth()->user();
        $user->forceFill(['home_view'=>(int)$user->home_view===$id?null:$id])->save();
        $this->dispatch('toast',message:__('Saved'));
    }

    public function favorite(): void
    {
        $id = $this->views()->find($this->viewId)?->id ?? abort(404);
        $pair = ['user_id' => auth()->id(), 'view_id' => $id];
        if (! DB::table('explorer_favorites')->where($pair)->delete()) {
            DB::table('explorer_favorites')->insertOrIgnore($pair);
        }
    }

    #[Renderless]
    public function completions(): array
    {
        $this->access();
        $projects = $this->projects()->when($this->project, fn ($q) => $q->where('id', $this->project))
            ->when(! $this->project && $this->appFilter !== '', fn ($q) => $q->where('id', $this->appFilter));
        $rows = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')
            ->join('streams as s', 's.id', 'i.stream_id')->whereIn('s.project_id', $projects->select('id'))
            ->when($this->source !== '', fn ($q) => $q->where('s.id', $this->source))
            ->orderByDesc('e.id')->limit(60)
            ->get(['i.status as state', 'e.level', 'e.environment as env', 's.name as stream', 'e.release_name as release', 'e.http_status as status', 'e.parse_state', 'e.field_category as category', 'e.facets']);
        $out = [];
        foreach ($rows as $row) {
            $fields = json_decode($row->facets ?? '{}', true);
            unset($row->facets);
            foreach ((array) $row + array_filter($fields ?? [], fn ($k) => Explorer::dynamic((string) $k), ARRAY_FILTER_USE_KEY) as $key => $value) {
                if (! is_scalar($value) || (string) $value === '' || mb_strlen((string) $value) > 100 || $value === '[masqué]') {
                    continue;
                }
                if (! isset($out[$key]) && count($out) >= 48) {
                    continue;
                }
                $out[$key][] = (string) $value;
            }
        }
        foreach ($out as $key => $values) {
            $counts = array_count_values($values);
            arsort($counts);
            $out[$key] = array_map('strval', array_slice(array_keys($counts), 0, 10));
        }
        foreach (['environment' => 'env', 'http_status' => 'status'] as $alias => $key) {
            if (isset($out[$key])) {
                $out[$alias] = $out[$key];
            }
        }

        return $out;
    }

    public function preset(string $name): void
    {
        $this->access();
        $fields = self::PRESETS[$name] ?? abort(422);
        if (count($this->cards) > 4) {
            $this->reportError('dimension', __('Make room for four widgets first.'));

            return;
        }
        foreach ($fields as $i => $field) {
            $this->cards[] = ['key' => bin2hex(random_bytes(5)), 'field' => $field, 'type' => $i === 3 ? 'table' : 'bars', 'wide' => false];
        }
    }

    public function inspectCard(int $index): void
    {
        $this->access();
        foreach ($this->cards[$index]['filters'] ?? [] as $field => $value) {
            if (in_array($field, self::FILTERS, true)) {
                $this->$field = $value;
            }
        }
        $this->detail = null;
        $this->resetPage();
    }

    public function drill(int $index, string $value, bool $exclude = false): void
    {
        $this->inspectCard($index);
        if (($this->cards[$index]['type']??'')==='security') {
            foreach(['debug','info','notice'] as $level) $this->refine('level',$level,true);
        }
        $this->refine($this->cards[$index]['field'] ?? abort(404), $value, $exclude);
    }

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
            'settings' => json_encode($this->only(self::FILTERS) + ['cards' => $this->cards, 'compare' => $this->compare], JSON_THROW_ON_ERROR)];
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
        $this->reset('compare', 'cards', 'viewId', 'viewName', 'shareView', 'mode');
        if (! $id) {
            return;
        }
        $view = $this->views()->find($id) ?? abort(404);
        $values = json_decode($view->settings, true, flags: JSON_THROW_ON_ERROR);
        foreach (array_merge(self::FILTERS, ['cards']) as $field) {
            $this->$field = $values[$field];
        }
        $this->compare = (bool) ($values['compare'] ?? false);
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
        if (in_array($this->chartType,['countries','points','heat','security'],true)) $this->dimension='geo.country_code';
        $this->validate(['dimension' => 'required|string|max:100', 'chartType' => 'in:bars,table,count,countries,points,heat,security']);
        try {
            Explorer::column($this->dimension);
        } catch (\InvalidArgumentException) {
            $this->reportError('dimension', __('Invalid field'));

            return;
        }
        if (count($this->cards) >= 8) {
            return;
        }
        if ($this->pinFilters && ! Explorer::valid($this->search)) {
            $this->reportError('search', __('Invalid query'));

            return;
        }
        $this->cards[] = ['key' => bin2hex(random_bytes(5)), 'field' => $this->dimension, 'type' => $this->chartType, 'wide' => !in_array($this->chartType,['bars','table','count'])]
            + ($this->pinFilters ? ['filters' => $this->only(self::FILTERS)] : []);
        $this->pinFilters = false;
    }

    public function customize(int $index, string $title, int $rows): void
    {
        if (! isset($this->cards[$index])) {
            return;
        }
        validator(compact('title', 'rows'), ['title' => 'string|max:60', 'rows' => 'in:3,5,8,12'])->validate();
        $this->cards[$index]['title'] = trim($title);
        $this->cards[$index]['rows'] = $rows;
    }

    public function arrange(int $index, string $action, int $target = 0): void
    {
        if (! isset($this->cards[$index])) {
            return;
        }
        if ($action === 'duplicate' && count($this->cards) < 8) {
            $copy = $this->cards[$index];
            $copy['key'] = bin2hex(random_bytes(5));
            array_splice($this->cards, $index + 1, 0, [$copy]);
        }
        if ($action === 'pin') {
            $this->cards[$index]['filters'] = $this->only(self::FILTERS);
        }
        if ($action === 'unpin') {
            unset($this->cards[$index]['filters']);
        }
        if ($action === 'width' && in_array($target, [1, 2, 3, 4], true)) {
            $this->cards[$index]['width'] = $target;
            $this->cards[$index]['wide'] = $target === 4;
        }
        if ($action === 'resize') {
            unset($this->cards[$index]['width']);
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

    private function charts($recent, $base): array
    {
        $reports = [];
        foreach ($this->cards as $card) {
            $col = Explorer::column($card['field']);
            $query = clone $recent;
            if (isset($card['filters'])) {
                $snapshot = clone $this;
                foreach ($card['filters'] as $field => $value) {
                    if (in_array($field, self::FILTERS, true)) {
                        $snapshot->$field = $value;
                    }
                }
                $query = $snapshot->filtered($base);
            }
            if (in_array($card['type'],['countries','points','heat','security'], true)) {
                $reports[]=\App\Geo::distribution($query,$card['type']);
                continue;
            }
            $query->whereRaw("$col is not null");
            $reports[] = $card['type'] === 'count' ? $query->count() :
                $query->selectRaw("$col as label, count(*) as hits")->groupByRaw($col)
                    ->orderByDesc('hits')->orderBy('label')->limit($card['rows'] ?? 8)->get();
        }

        return $reports;
    }
}
