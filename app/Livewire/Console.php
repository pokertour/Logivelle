<?php

namespace App\Livewire;

use App\Archive;
use App\Incidents;
use App\LogParser;
use App\Models\User;
use App\Operations;
use App\Security;
use App\Tickets;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Console extends Component
{
    use ToastErrors, StreamEditor;

    use WithPagination;

    #[Locked]
    public ?int $project = null;

    #[Locked]
    public bool $setup = false;

    public string $stream = '';

    public string $email = '';

    public string $role = 'reader';

    public string $alert = '';

    public string $appFilter = '';

    public bool $calendar = false;

    public string $search = '';

    public string $level = '';

    public string $env = '';

    public string $source = '';

    public string $status = '';

    public string $mode = 'events';

    public int $incidentRank = 4;

    public int $resolveDays = 0;

    public string $note = '';

    public int $days = 30;

    public int $quota = 1000;

    use LogWindow, ExplorerTools;

    public function purge()
    {
        $this->manage();
        DB::table('issues')->whereIn('stream_id', $this->streams()->select('id'))->delete();
        Security::record('events.purged', 'project:'.$this->project);
        if (Archive::collect($this->project)) {
            $this->reportError('archive', __('External deletion pending.'));
        } else {
            $this->dispatch('toast', message: __('Purge complete'));
        }
    }

    #[Locked]
    public bool $showSettings = false;

    #[Url]
    public ?int $detail = null;

    public function mount(?int $project = null)
    {
        $this->project = $project;
        if (request()->routeIs('project.incidents')) {
            $this->mode = 'issues';
        }
        $this->showSettings = request()->routeIs('project.settings');
        if ($project) {
            $p = $this->projects()->find($project);
            abort_unless($p, 403);
            $this->days = $p->days;
            $this->incidentRank = $p->incident_rank;
            $this->resolveDays = $p->resolve_days;
            if (request()->filled('incident')) {
                $this->detail = DB::table('events')->where('issue_id', request()->integer('incident'))
                    ->whereIn('issue_id', DB::table('issues')->whereIn('stream_id', $this->streams()->select('id'))->select('id'))->max('id') ?? abort(404);
            }
            if (request()->integer('sample')) {
                $this->detail = Operations::events($project)->where('s.deleting', false)
                    ->where('e.id', request()->integer('sample'))->value('e.id') ?? abort(404);
            }
            $this->quota = $p->quota;
            if ($this->access() === 'admin') {
                $this->setup = ! $this->showSettings && ! $p->deleting && $this->mode === 'events'
                    && ! DB::table('issues')->whereIn('stream_id', $this->streams()->select('id'))->exists();
                $this->alert = $p->alert ?? '';
                if ($this->showSettings && request()->integer('edit')) {
                    $this->openStream(request()->integer('edit'));
                }
            }
        }
        $home=session()->pull('personal_start');
        if (!$project && session()->has('global_search')) {
            $this->search=(string)session()->pull('global_search');
        } elseif (!$project && $home && !request()->query() && ($view=QuickFind::views()->find($home))) {
            if ($view->project_id) {
                $this->redirect('/'.$view->project_id.'?view='.$view->id,navigate:true);
                return;
            }
            $this->openView($view->id);
        }
        if (!$this->showSettings && request()->integer('view')) {
            $this->openView(request()->integer('view'));
        }
    }

    private function projects()
    {
        return DB::table('projects')->when(! auth()->user()->admin, fn ($q) => $q->whereIn('id', DB::table('members')->where('user_id', auth()->id())->select('project_id')));
    }

    private function members()
    {
        return DB::table('members')->where('project_id', $this->project);
    }

    private function access()
    {
        if (! $this->project) {
            return 'reader';
        }
        if (auth()->user()->admin) {
            return 'admin';
        }

        return $this->members()->where('user_id', auth()->id())->value('role') ?? abort(403);
    }

    private function manage()
    {
        abort_unless($this->access() === 'admin', 403);
    }

    private function edit()
    {
        abort_unless(in_array($this->access(), ['admin', 'developer']), 403);
    }

    private function streams()
    {
        return DB::table('streams')->where('project_id', $this->project);
    }

    public function member()
    {
        $this->manage();
        $this->email = strtolower(trim($this->email));
        $this->validate(['email' => 'required|email|exists:users', 'role' => 'in:reader,developer,admin']);
        $id = User::whereEmail($this->email)->firstOrFail()->id;
        DB::table('members')->updateOrInsert(['project_id' => $this->project, 'user_id' => $id], ['role' => $this->role]);
        Security::record('member.'.$this->role, 'project:'.$this->project.'/user:'.$id);
        $this->reset('email', 'role');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function remove(int $id)
    {
        $this->manage();
        $this->members()->where('user_id', $id)->delete();
        DB::table('issues')->whereIn('stream_id', $this->streams()->select('id'))->where('assignee', $id)->update(['assignee' => null]);
        Security::record('member.removed', 'project:'.$this->project.'/user:'.$id);
        DB::table('subscriptions')->where('user_id', $id)->where('project_id', $this->project)->delete();
        DB::table('read_tokens')->where('user_id', $id)->where('project_id', $this->project)->delete();
        $this->dispatch('toast', message: __('Saved'));
    }

    public function settings()
    {
        $this->manage();
        $this->validate(['incidentRank' => 'required|integer|between:0,7', 'resolveDays' => 'required|integer|between:0,3650', 'quota' => 'required|integer|min:1|max:1000000', 'days' => 'required|integer|min:1|max:3650', 'alert' => 'nullable|email|max:254']);
        DB::table('projects')->where('id', $this->project)->update(['incident_rank' => $this->incidentRank, 'resolve_days' => $this->resolveDays, 'quota' => $this->quota, 'days' => $this->days, 'alert' => $this->alert ?: null]);
        Security::record('settings.updated', 'project:'.$this->project);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function addStream()
    {
        $this->edit();
        $this->validate(['stream' => ['required', 'max:80', Rule::unique('streams', 'name')->where('project_id', $this->project)]]);
        $id = DB::transaction(function () {
            abort_unless(DB::table('projects')->where('deleting', false)->lockForUpdate()->find($this->project), 409);
            return DB::table('streams')->insertGetId(['preset' => 'auto', 'name' => $this->stream, 'project_id' => $this->project]);
        });
        Security::record('stream.created', 'project:'.$this->project);
        $this->reset('stream');
        if ($this->editor === 0) {
            $this->editor = null;
            $this->redirect('/'.$this->project.'/integrations/'.$id, navigate: true);
        }
        $this->dispatch('toast', message: __('Saved'));
    }

    public function deleteStream(int $id, string $confirmation)
    {
        $this->manage();
        DB::transaction(function () use ($id, $confirmation) {
            $stream = $this->streams()->where('deleting', false)->lockForUpdate()->find($id) ?? abort(404);
            abort_unless($confirmation === $stream->name, 422);
            Archive::retireStreams($this->project, $id);
            Security::record('stream.deletion_requested', 'project:'.$this->project.'/stream:'.$id);
        });

        Archive::collect($this->project, $id);
        $pending = $this->streams()->where('id', $id)->exists();
        $this->dispatch('toast', message: $pending ? __('Archive cleanup pending') : __('Stream deleted'));
    }

    public function rotate(int $id, bool $revoke = false, bool $firstOnly = false)
    {
        $this->manage();
        $token = 'lv_'.bin2hex(random_bytes(32));
        $days = Security::policy()->key_days;
        $changed = $this->streams()->where('agents_only', false)->where('deleting', false)->where('id', $id)
            ->when($firstOnly, fn ($query) => $query->whereNull('digest'))->update([
            'digest' => $revoke ? null : hash('sha256', $token),
            'key_expires_at' => $days && ! $revoke ? now()->addDays($days) : null,
        ]);
        if (! $changed && $firstOnly) {
            $this->reportError('stream', __('Stream changed. Check its settings.'));
        }
        if ($changed) {
            Security::record($revoke ? 'key.revoked' : 'key.rotated', 'stream:'.$id);
            $this->dispatch('toast', message: __('Saved'));
        }
        if ($changed && ! $revoke) {
            $this->dispatch('key-created', token: $token);
        }
    }

    private function incident(int $id)
    {
        $this->edit();
        $issue = DB::table('issues as i')->join('streams as s', 's.id', '=', 'i.stream_id')
            ->join('projects as p', 'p.id', '=', 's.project_id')->where('s.project_id', $this->project)
            ->whereColumn('i.severity', '>=', 'p.incident_rank')->where('i.id', $id)
            ->first(['i.*', 's.project_id']) ?? abort(404);
        $issue->level = Operations::LEVELS[$issue->severity];

        return $issue;
    }

    public function change(int $id, string $status, ?int $hours = null)
    {
        $issue = $this->incident($id);
        abort_unless(in_array($status, ['open', 'working', 'waiting', 'resolved', 'ignored'], true), 422);
        abort_if($hours !== null && ($status !== 'ignored' || ! in_array($hours, [1, 24, 168], true)), 422);
        DB::transaction(fn () => Incidents::transition($issue, $status, auth()->id(), $hours));
        $this->dispatch('toast', message: __('Saved'));
    }

    private function candidates()
    {
        return User::where(fn ($query) => $query->where('admin', true)->orWhereIn('id', $this->members()->select('user_id')));
    }

    public function assign(int $id, ?int $user)
    {
        $this->incident($id);
        $name = $user === null ? null : ($this->candidates()->find($user) ?? abort(403))->name;
        DB::table('issues')->where('id', $id)->update(['assignee' => $user]);
        Incidents::history($id, 'assigned', $name ?? '—', auth()->id());
        if ($user) {
            \App\Notices::publish($this->project, 'Assigned to you', $id, $user);
        }
        $this->dispatch('toast', message: __('Saved'));
    }

    public function comment(int $id)
    {
        $this->incident($id);
        $this->validate(['note' => 'required|string|max:2000']);
        Incidents::history($id, 'comment', LogParser::clean($this->note), auth()->id());
        $this->reset('note');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function ticket(int $id, string $driver, string $revision)
    {
        $issue = $this->incident($id);
        abort_unless(isset(Tickets::DRIVERS[$driver]), 422);
        if (Tickets::open($issue, $driver, $revision)) {
            $this->dispatch('toast', message: __('Ticket created'));
        } else {
            $this->reportError('ticket', __('Check the remote tool before trying again.'));
        }
    }

    public function resetTicket(int $id, string $driver)
    {
        $this->manage();
        $this->incident($id);
        $removed = DB::table('incident_tickets')->where(['issue_id' => $id, 'driver' => $driver])
            ->where(fn ($q) => $q->where('state', 'uncertain')->orWhere(fn ($q) => $q->where('state', 'pending')->where('created_at', '<', now()->subMinutes(5))))->delete();
        if ($removed) {
            Incidents::history($id, 'reset', $driver, auth()->id());
        }
    }

    public function updated($key)
    {
        if ($key === 'detail') {
            $this->reset('note');
        }
        if ($key === 'appFilter' && $this->appFilter !== '' && $this->source !== ''
            && ! DB::table('streams')->where('id', $this->source)
                ->whereIn('project_id', $this->projects()->where('id', $this->appFilter)->select('id'))->exists()) {
            $this->reset('source');
        }
        if ($key === 'mode') {
            $this->reset('status');
        }
        if (in_array($key, ['parseState', 'httpCode', 'releaseFilter', 'appFilter', 'since', 'search', 'env', 'level', 'status', 'source', 'mode'])) {
            $this->resetPage();
            $this->detail = null;
        }
    }

    public function applyDashboardFilters(array $draft): bool
    {
        $inputs = ['search', 'source', 'appFilter', 'level', 'env', 'parseState', 'releaseFilter', 'httpCode', 'status'];
        $values = [];
        foreach (array_merge($inputs, ['country', 'asn', 'field', 'value']) as $key) {
            $value = $draft[$key] ?? '';
            abort_unless(is_string($value) && mb_strlen($value) <= 500, 422);
            $values[$key] = trim($value);
        }
        try {
            foreach (['source', 'appFilter'] as $id) {
                if ($values[$id] !== '' && ! preg_match('/^[1-9][0-9]{0,17}$/D', $values[$id])) {
                    throw new \InvalidArgumentException;
                }
            }
            $query = $values['search'];
            foreach ([['geo.country_code', strtoupper($values['country'])], ['geo.asn', strtoupper($values['asn'])], [$values['field'], $values['value']]] as [$field, $term]) {
                if ($term !== '') {
                    $query = \App\Explorer::refine($query, $field, $term, false);
                }
            }
            if (! \App\Explorer::valid($query) || ($values['field'] !== '' && $values['value'] === '')) {
                throw new \InvalidArgumentException;
            }
        } catch (\InvalidArgumentException) {
            return false;
        }
        $values['search'] = $query;
        foreach ($inputs as $key) {
            $this->$key = $values[$key];
        }
        if ($draft['removeField'] ?? false) {
            $this->reset('fieldName', 'fieldValue');
        }
        $this->detail = null;
        $this->resetPage();

        return true;
    }

    public function clearFilters(): void
    {
        $this->reset('fieldName','fieldValue','parseState', 'httpCode', 'releaseFilter', 'appFilter', 'startAt', 'endAt', 'search', 'source', 'env', 'level', 'since', 'status', 'detail');
        $this->resetPage();
    }

    private function filtered($base)
    {
        $query = Operations::search(clone $base, $this->search);
        if ($this->mode === 'issues' || $this->status !== '') {
            $query->whereColumn('i.severity', '>=', 'p.incident_rank');
        }
        foreach (['e.environment' => $this->env, 'e.level' => $this->level, 'i.status' => $this->status, 's.id' => $this->source] as $k => $v) {
            if ($v !== '') {
                $query->where($k, $v);
            }
        }
        if (! $this->project && $this->appFilter !== '') {
            $query->where('s.project_id', $this->appFilter);
        }
        $this->filterWindow($query);
        return $query;
    }

    public function render()
    {
        $access = $this->access();
        $projects = $this->projects()->orderBy('name')->get(['id', 'name', 'days']);
        $current = $projects->firstWhere('id', $this->project);
        abort_if($this->project !== null && ! $current, 403);
        $streams = DB::table('streams')->whereIn('project_id', $projects->pluck('id'))->when($current, fn ($q) => $q->where('project_id', $current->id))->get(['id', 'project_id', 'name', 'heartbeat', 'deleting', 'ingest_mode', 'agents_only', 'api_only', 'preset', 'parser_id', 'retention_hours', 'key_expires_at', DB::raw('digest is not null as active')]);
        $members = $access === 'admin' ? $this->members()->join('users', 'users.id', '=', 'members.user_id')->get(['user_id', 'email', 'role']) : [];
        foreach ($streams as $stream) {
            $stream->active = $stream->active && (! $stream->key_expires_at || $stream->key_expires_at > now()->toDateTimeString());
        }
        $base = DB::table('events as e')->join('issues as i', 'e.issue_id', '=', 'i.id')->join('streams as s', 'i.stream_id', '=', 's.id')->join('projects as p', 's.project_id', '=', 'p.id')->whereIn('s.id', $streams->pluck('id'));
        $agentLinked = $current && $this->setup && DB::table('agent_routes')->whereIn('stream_id', $streams->pluck('id'))->exists();
        $received = $this->setup && $access === 'admin' ? (clone $base)->min('e.id') : null;
        $query = $this->filtered($base);
        $recent = clone $query;
        $views = $this->views()->select(['id','name','shared','user_id'])
            ->selectSub(DB::table('explorer_favorites')->selectRaw('count(*)')->whereColumn('view_id','explorer_views.id')->where('user_id',auth()->id()),'starred')
            ->orderByDesc('starred')->orderBy('name')->get();
        $recentQueries = session($this->historyKey(), []);
        $charts = $this->showSettings ? [] : $this->charts($recent, $base);
        [$start, $end] = $this->windowBounds();
        if (! $start) {
            $first = (clone $recent)->min('e.received');
            $start = $first ? \Carbon\CarbonImmutable::parse($first, 'UTC') : $end->subDay();
            $start = min($start, $end->subDay());
        }
        $calendarDays = [];
        if ($this->calendar && !$this->showSettings) {
            $snapshot = clone $this;
            $snapshot->since = '';
            $begin = $end->startOfDay()->subDays(83);
            $counts = $snapshot->filtered($base)->whereBetween('e.received', [$begin,$end])
                ->selectRaw('date(e.received) as day_key, count(*) as hits')
                ->groupByRaw('date(e.received)')->pluck('hits','day_key');
            for ($day = $begin; $day <= $end; $day = $day->addDay()) {
                $calendarDays[$day->toDateString()] = $counts[$day->toDateString()] ?? 0;
            }
        }
        $width = max(1, (int) ceil(($end->timestamp - $start->timestamp + 1) / 24));
        $epoch = match (DB::getDriverName()) {
            'sqlite' => "cast(strftime('%s', e.received) as integer)",
            'pgsql' => 'extract(epoch from e.received)',
            default => "timestampdiff(second, '1970-01-01', e.received)",
        };
        $bucket = DB::getDriverName() === 'sqlite'
            ? "cast(($epoch - {$start->timestamp}) / $width as integer)"
            : "floor(($epoch - {$start->timestamp}) / $width)";
        $series = array_fill(0, 24, [0,0,0]);
        $ticks = [];
        foreach ($series as $i => $_) {
            $ticks[] = $start->addSeconds($i * $width)->format($width < 60 ? 'H:i:s' : ($width < 3600 ? 'H:i' : 'm-d H:i'));
        }
        foreach ((clone $recent)->selectRaw("$bucket as bucket, e.level, count(*) as amount")->groupByRaw("$bucket, e.level")->get() as $row) {
            $index = match ($row->level) {
                'warning' => 1,
                'debug','info','notice' => 0,
                default => 2,
            };
            $series[(int) $row->bucket][$index] += $row->amount;
        }
        $trends = [1=>array_fill(0,24,0), 2=>array_fill(0,24,0)];
        if (!$this->showSettings) {
            foreach ((clone $recent)->whereColumn('i.severity','>=','p.incident_rank')
                ->selectRaw("$bucket as slot, count(distinct i.id) as groups_seen, count(distinct case when i.status in ('open','working','waiting') then i.id end) as pending")
                ->groupByRaw($bucket)->get() as $group) {
                $trends[1][(int)$group->slot] = $group->groups_seen;
                $trends[2][(int)$group->slot] = $group->pending;
            }
        }
        $stats = Operations::dashboardStats(clone $recent);
        $previous = null;
        if ($this->compare && $this->since !== '' && !$this->showSettings) {
            $snapshot = clone $this;
            $snapshot->since = '';
            $seconds = $end->timestamp - $start->timestamp + 1;
            $from = $start->subSeconds($seconds);
            $previous = Operations::dashboardStats($snapshot->filtered($base)
                ->where('e.received', '>=', $from)->where('e.received', '<', $start));
            $previous->from = $from->toDateTimeString();
            $previous->until = $start->subSecond()->toDateTimeString();
        }
        $selected = \App\EventDetails::load($base, $this->detail);
        $history = $tickets = $drivers = $people = [];
        if ($selected && $selected->severity >= $selected->incident_rank && $current) {
            $history = DB::table('incident_history as h')->leftJoin('users as u', 'u.id', '=', 'h.user_id')->where('issue_id', $selected->issue_id)->orderByDesc('h.id')->limit(100)->get(['h.*', 'u.name']);
            if ($history->isNotEmpty()) {
                $releases = DB::table('deployments')->where('stream_id',$selected->stream_id)
                    ->where('environment',$selected->environment)->where('created_at','>=',$history->last()->created_at)
                    ->latest('id')->limit(20)->get()->map(fn($d)=>(object)['id'=>'release-'.$d->id,'created_at'=>$d->created_at,
                        'name'=>null,'user_id'=>null,'action'=>'Deployment','note'=>$d->release_name]);
                $history = $history->concat($releases)->sortByDesc('created_at');
            }
            $tickets = DB::table('incident_tickets')->where('issue_id', $selected->issue_id)->get()->keyBy('driver');
            $drivers = $access === 'reader' ? [] : Tickets::destinations($this->project);
            $people = $access === 'reader' ? [] : $this->candidates()->pluck('name', 'id');
        }
        // A log page only needs 21 rows. Aggregate the complete range only in incident mode.
        $listing = $query;
        $occurrences = DB::raw('1 as occurrences');
        if ($this->mode === 'issues') {
            $ids = $query->selectRaw('max(e.id) as latest,count(*) as occurrences')->groupBy('e.issue_id');
            $listing = $base->joinSub($ids, 'g', 'g.latest', '=', 'e.id');
            $occurrences = 'g.occurrences';
        }
        $rows = $listing->select('e.id', 'e.issue_id', 'e.facets', DB::raw('coalesce(i.summary,e.message) as message'), 'e.level', 'e.environment', 'e.received', 's.name as stream', 'p.name as project', 'i.status', 'i.regression', 'i.severity', 'p.incident_rank', $occurrences)->orderByDesc('e.id')->simplePaginate(20);
        $fieldHints = $rows->getCollection()->flatMap(fn ($row) => array_keys(json_decode($row->facets ?? '{}', true)))->unique()->take(40)->values()->all();

        $formats = $current && ($this->showSettings || $this->editor !== null)
            ? DB::table('parsers')->where('project_id', $current->id)->pluck('name', 'id') : [];
        return view('livewire.console', compact('calendarDays','trends','previous','recentQueries','formats','fieldHints','views','charts','start','width','end','ticks','agentLinked', 'received', 'series', 'access', 'projects', 'current', 'members', 'streams', 'rows', 'stats', 'selected','history','tickets','drivers','people'));
    }
}
