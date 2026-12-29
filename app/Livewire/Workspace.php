<?php

namespace App\Livewire;

use App\Alerts;
use App\Archive;
use App\Operations;
use App\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Workspace extends Component
{
    use ToastErrors;
    use LogWindow;

    #[Locked]
    public int $project;

    public ?int $detail = null;

    #[Locked]
    public string $tab;

    #[Url(as: 'q')]
    public string $expression = '';

    #[Locked]
    public ?int $ceiling = null;

    public string $name = '';

    public bool $shared = false;

    public string $kind = 'count';

    public ?int $stream = null;

    public int $minutes = 5;

    public string $geoQuery = '';
    public string $geoGroup = '';

    public int $multiplier = 0;
    public int $cooldown = 0;
    public int $escalation = 0;

    public int $threshold = 10;

    public string $level = 'error';

    public string $environment = '';

    private function application()
    {
        return Alerts::projects(auth()->user())->find($this->project) ?? abort(403);
    }

    private function admin(): bool
    {
        return auth()->user()->admin || \App\Access::members()->where(['user_id' => auth()->id(), 'project_id' => $this->project, 'role' => 'admin'])->exists();
    }

    private function streams()
    {
        return DB::table('streams')->where('project_id', $this->project);
    }

    private function searches()
    {
        return DB::table('saved_searches')->where('project_id', $this->project)
            ->where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('shared', true));
    }

    #[Locked]
    public int $liveRevision=0;

    #[Locked]
    public int $lastLiveRender=0;

    public function refreshTail():bool
    {
        $this->application();
        abort_unless($this->tab==='tail',403);
        if($this->detail!==null || $this->ceiling!==null){
            $this->skipRender();
            return false;
        }
        $latest=(int)Operations::events($this->project)->where('s.deleting',false)->max('e.id');
        $changed=$this->liveRevision!==$latest;
        if(!$changed && now()->timestamp-$this->lastLiveRender<60){
            $this->skipRender();
        }else{
            $this->liveRevision=$latest;
            $this->lastLiveRender=now()->timestamp;
        }
        return $changed;
    }

    public function freeze(?int $visible = null)
    {
        $this->application();
        $this->ceiling = $this->ceiling === null ? ($visible ?? (int) Operations::events($this->project)->max('e.id')) : null;
    }

    public function saveSearch()
    {
        $this->application();
        $this->validate(['name' => 'required|string|max:60', 'expression' => 'required|string|max:500']);
        DB::table('saved_searches')->updateOrInsert(['project_id' => $this->project, 'user_id' => auth()->id(), 'name' => trim($this->name)], ['expression' => $this->expression, 'shared' => $this->shared]);
        $this->reset('name', 'shared');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function applySearch(int $id)
    {
        $this->application();
        $this->expression = ($this->searches()->find($id) ?? abort(404))->expression;
    }

    public function forgetSearch(int $id)
    {
        $this->application();
        $this->searches()->where('user_id', auth()->id())->where('id', $id)->delete();
        $this->dispatch('toast', message: __('Saved'));
    }

    #[Locked]
    public ?array $simulation = null;

    public function alertPolicy(int $digest, int $delay): void
    {
        $this->application();
        abort_unless($this->admin(),403);
        validator(compact('digest','delay'),['digest'=>'integer|between:0,1440','delay'=>'integer|between:0,43200'])->validate();
        DB::table('projects')->where('id',$this->project)->update(['digest_minutes'=>$digest,'unclaimed_minutes'=>$delay]);
        Security::record('alerts.policy','project:'.$this->project);
        $this->dispatch('toast',message:__('Saved'));
    }

    public function scheduleWindow(?int $source, string $start, string $end): void
    {
        $this->application();
        abort_unless($this->admin() && ($source === null || $this->streams()->find($source)),403);
        validator(compact('start','end'),[
            'start'=>'required|date_format:Y-m-d\TH:i',
            'end'=>'required|date_format:Y-m-d\TH:i|after:start|after:now',
        ])->validate();
        DB::table('alert_windows')->insert(['project_id'=>$this->project,'stream_id'=>$source,
            'starts'=>str_replace('T',' ',$start).':00','ends'=>str_replace('T',' ',$end).':00']);
        Security::record('alerts.window','project:'.$this->project);
        $this->dispatch('toast',message:__('Saved'));
    }

    public function cancelWindow(int $id): void
    {
        $this->application();
        abort_unless($this->admin(),403);
        abort_unless(DB::table('alert_windows')->where('project_id',$this->project)->where('id',$id)->delete(),404);
        Security::record('alerts.cancel','project:'.$this->project);
        $this->dispatch('toast',message:__('Saved'));
    }

    public function addMonitor(bool $preview = false)
    {
        $this->application();
        abort_unless($this->admin(), 403);
        $this->simulation = null;
        $this->validate([
            'kind' => 'required|in:count,heartbeat,cron,silence',
            'name' => $preview ? ['nullable','string'] : ['required', 'string', 'max:60', Rule::unique('monitors')->where('stream_id', $this->stream)],
            'stream' => 'required|integer',
            'minutes' => 'required|integer|between:1,43200',
            'multiplier' => 'required|integer|between:0,100',
            'cooldown' => 'required|integer|between:0,43200',
            'escalation' => 'required|integer|between:0,43200',
            'threshold' => 'required|integer|between:1,10000000',
            'geoQuery' => 'nullable|string|max:500',
            'geoGroup' => 'nullable|in:country,new',
            'level' => 'required|in:debug,info,notice,warning,error,critical,alert,emergency',
            'environment' => 'nullable|string|max:80',
        ]);
        abort_unless($this->streams()->find($this->stream), 403);
        if (!\App\Explorer::valid($this->geoQuery)) {
            $this->addError('geoQuery',__('Invalid query'));
            return;
        }
        $draft = [
            'name' => $this->name, 'kind' => $this->kind, 'stream_id' => $this->stream, 'minutes' => $this->minutes,
            'multiplier' => $this->kind === 'count' && !$this->geoGroup ? $this->multiplier : 0,
            'cooldown' => $this->cooldown,
            'escalate_after' => $this->escalation,
            'geo_query' => $this->kind==='count' ? trim($this->geoQuery) ?: null : null,
            'geo_group' => $this->kind==='count' ? $this->geoGroup ?: null : null,
            'threshold' => $this->threshold, 'level' => $this->level, 'environment' => $this->kind === 'count' && trim($this->environment) !== '' ? trim($this->environment) : null, 'created_at' => now(),
        ];
        if ($preview) {
            abort_unless(in_array($this->kind,['count','silence'],true),422);
            $draft['project_id'] = $this->project;
            $draft['created_at'] = now()->subMinutes($this->minutes)->toDateTimeString();
            $this->simulation = Operations::evaluate((object)$draft);
            return;
        }
        $id = DB::table('monitors')->insertGetId($draft);
        Security::record('monitor.created', 'monitor:'.$id);
        $this->reset('name');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function updatePolicy(int $id, int $factor, int $delay, int $quiet): void
    {
        $this->application();
        abort_unless($this->admin(), 403);
        $monitor = DB::table('monitors')->whereIn('stream_id', $this->streams()->select('id'))->find($id);
        abort_unless($monitor, 404);
        validator(compact('factor', 'delay', 'quiet'), [
            'factor' => 'integer|between:0,100',
            'delay' => 'integer|between:0,43200',
            'quiet' => 'integer|between:0,43200',
        ])->validate();
        DB::table('monitors')->where('id', $id)->update([
            'multiplier' => $monitor->kind === 'count' && ! $monitor->geo_group ? $factor : 0,
            'escalate_after' => $delay,
            'cooldown' => $quiet,
        ]);
        Security::record('monitor.policy', 'monitor:'.$id);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function maintenance(int $id, ?string $start = null, ?string $end = null): void
    {
        $this->application();
        abort_unless($this->admin(), 403);
        if ($start !== null || $end !== null) {
            validator(compact('start', 'end'), [
                'start' => 'required|date_format:Y-m-d\\TH:i',
                'end' => 'required|date_format:Y-m-d\\TH:i|after:start|after:now',
            ])->validate();
        }
        $monitor = DB::table('monitors')->whereIn('stream_id', $this->streams()->select('id'))->find($id);
        abort_unless($monitor, 404);
        DB::table('monitors')->where('id', $id)->update([
            'mute_from' => $start ? str_replace('T', ' ', $start).':00' : null,
            'mute_until' => $end ? str_replace('T', ' ', $end).':00' : null,
        ]);
        Security::record('monitor.maintenance', 'monitor:'.$id);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function removeMonitor(int $id)
    {
        $this->application();
        abort_unless($this->admin(), 403);
        abort_unless(DB::table('monitors')->whereIn('stream_id', $this->streams()->select('id'))->where('id', $id)->delete(), 404);
        Security::record('monitor.removed', 'monitor:'.$id);
        $this->dispatch('toast', message: __('Saved'));
    }

    public string $archiveTerm = '';

    #[Locked]
    public array $archiveResults = [];

    public function searchArchive(bool $older = false): void
    {
        $application = $this->application();
        abort_unless($this->tab === 'volume' && !$application->deleting, 403);
        $this->validate(['archiveTerm' => 'required|string|min:3|max:120']);
        $term = trim($this->archiveTerm);
        if (mb_strlen($term) < 3) {
            $this->addError('archiveTerm', __('Enter at least three characters.'));
            return;
        }
        $cursor = $older && ($this->archiveResults['term'] ?? '') === $term ? ($this->archiveResults['next'] ?? null) : null;
        $blocks = DB::table('log_blocks as b')->join('streams as s','s.id','b.stream_id')
            ->where('s.project_id',$this->project)->where('s.deleting',false)->where('b.ready',true)
            ->when($cursor,fn($q)=>$q->where('b.id','<',$cursor))
            ->orderByDesc('b.id')->limit(6)->pluck('b.id');
        $hits = [];
        $failed = 0;
        $checked = 0;
        foreach ($blocks->take(5) as $id) {
            try {
                $block = DB::table('log_blocks')->whereIn('stream_id',$this->streams()->where('deleting',false)->select('id'))->find($id);
                if (!$block) continue;
                $payloads = json_decode(Archive::decoded($block),true,512,JSON_THROW_ON_ERROR);
                unset($block);
                $matches = [];
                foreach ($payloads as $event => $payload) {
                    if (mb_stripos($payload,$term) !== false) $matches[] = $event;
                }
                unset($payloads);
                $checked++;
                if ($matches && count($hits) < 50) {
                    $rows = Operations::events($this->project)->where('e.block_id',$id)->where('s.deleting',false)
                        ->whereIn('e.id',$matches)->orderByDesc('e.id')->limit(50-count($hits))
                        ->get(['e.id','e.received','e.level','s.name as stream']);
                    foreach ($rows as $row) $hits[] = (array)$row;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }
        $this->archiveResults = compact('term','hits','failed','checked') + ['next'=>$blocks->count()>5?$blocks[4]:null];
    }

    private function volume()
    {
        $stats = Archive::stats($this->project);
        $streams = Operations::volumeByStream($this->project);
        $blocks = DB::table('log_blocks')->whereIn('stream_id', $this->streams()->select('id'))
            ->whereExists(fn ($q) => $q->from('events')->whereColumn('events.block_id', 'log_blocks.id'))
            ->groupBy('stream_id')->selectRaw('stream_id,sum(bytes) as bytes')->pluck('bytes', 'stream_id');
        $daily = $streams->sum('weekly') / 7;

        return compact('stats', 'streams', 'blocks', 'daily');
    }

    public function render()
    {
        $application = $this->application();
        $extra = match ($this->tab) {
            'tail' => [
                'selected' => \App\EventDetails::load(Operations::events($this->project)->join('projects as p', 'p.id', '=', 's.project_id'), $this->detail),
                'searches' => $this->searches()->orderBy('name')->get(),
                'events' => $this->filterWindow(Operations::search(Operations::events($this->project), $this->expression))
                    ->when($this->ceiling !== null, fn ($q) => $q->where('e.id', '<=', $this->ceiling))
                    ->orderByDesc('e.id')->limit(60)->get(['e.id', 'e.received', 'e.level', 'e.environment', 'e.request_id', 'e.release_name', 'e.http_status', 's.name as stream', DB::raw('coalesce(i.summary,e.message) as message')]),
            ],
            'monitors' => [
                'canManage' => $this->admin(),
                'policy' => $application,
                'windows' => DB::table('alert_windows')->where('project_id',$this->project)->where('ends','>',now())->orderBy('starts')->get(),
                'streams' => $this->streams()->get(['id', 'name', 'heartbeat'])->keyBy('id'),
                'monitors' => DB::table('monitors')->whereIn('stream_id', $this->streams()->select('id'))->latest('id')->get(),
            ],
            'releases' => [
                'releases' => Operations::events($this->project)->whereNotNull('e.release_name')->groupBy('e.release_name', 'e.environment')
                    ->selectRaw("e.release_name,e.environment,count(*) as total,max(e.received) as recent,sum(case when e.level in ('error','critical','alert','emergency') then 1 else 0 end) as errors")
                    ->orderByDesc('recent')->limit(50)->get(),
                'deploys' => DB::table('deployments as d')->join('streams as s', 's.id', '=', 'd.stream_id')->where('s.project_id', $this->project)
                    ->orderByDesc('d.id')->limit(30)->get(['d.*', 's.name as stream']),
            ],
            'volume' => $this->volume(),
            default => abort(404),
        };

        return view('livewire.workspace', compact('application') + $extra);
    }
}
