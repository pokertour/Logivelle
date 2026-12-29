<?php

namespace App\Mcp;

use App\Alerts;
use App\EventDetails;
use App\Explorer;
use App\LogParser;
use App\Operations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class ScopedTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        $fields = ['application_id' => $schema->integer()->required()];
        if ($this instanceof Anomalies) {
            $fields['include_pulse'] = $schema->boolean()->description('Include last-minute stream counts and number of recently seen agents.');
        }
        if ($this instanceof ActivityReport) {
            $fields['cadence'] = $schema->string()->description('daily, weekly (default), monthly');
            $fields['compare'] = $schema->boolean()->description('Compare with previous period (default true)');
        }
        if ($this instanceof MonitorHistory) {
            $fields['include_policy'] = $schema->boolean()->description('Include grouping, incident escalation and upcoming maintenance.');
        }
        if ($this instanceof SecurityTimeline) {
            $fields['ip'] = $schema->string()->description('Exact indexed IP or pseudonym');
            $fields['account'] = $schema->string()->description('Exact indexed account');
            $fields['hours'] = $schema->integer()->description('From 1 to 168 hours, default 24');
            $fields['offset'] = $schema->integer()->description('Rows to skip, 0 to 1950');
        }
        if ($this instanceof EventTimeline) {
            $fields['event_id'] = $schema->integer()->required();
            $fields['exact'] = $schema->boolean()->description('Only include request, trace or correlation ID matches and the anchor. Overrides nearby.');
            $fields['nearby'] = $schema->boolean()->description('Include weak proximity matches within two seconds.');
        }
        if ($this instanceof Event) {
            $fields['context_size']=$schema->integer()->description('1 to 25 events on either side in the same stream');
            $fields['event_id'] = $schema->integer()->required();
        }
        if (str_starts_with($this->name,"geo_") || $this instanceof SearchLogs || $this instanceof Statistics) {
            $fields['query'] = $schema->string()->description('Logivelle expression. For example level:error AND status:>=500 -env:local OR tags.method:POST. Empty matches all.');
            $fields['hours'] = $schema->integer()->description('Rolling UTC window, 1 to 2160 hours, default 24.');
            $fields['stream_id'] = $schema->integer();
        }
        if ($this instanceof SearchLogs || $this instanceof GeoSearch) {
            $fields['before_id'] = $schema->integer()->description('Exclusive cursor for the next page, descending IDs.');
        }
        if ($this instanceof Statistics) {
            $fields['compare'] = $schema->boolean()->description('Include totals for the preceding equal UTC window.');
            $fields['group_by'] = $schema->string()->description('level, stream, env, status, release or indexed JSON field.');
        }

        return $fields;
    }

    public function handle(Request $request): Response
    {
        $args = $request->validate(['exact'=>'sometimes|boolean','context_size'=>'sometimes|integer|between:1,25','nearby'=>'sometimes|boolean','compare'=>'sometimes|boolean','application_id' => 'required|integer|min:1', 'query' => 'sometimes|string|max:500', 'stream_id' => 'sometimes|integer|min:1', 'event_id' => (($this instanceof Event || $this instanceof EventTimeline) ? 'required' : 'sometimes').'|integer|min:1', 'hours' => 'sometimes|integer|min:1|max:2160', 'group_by' => 'sometimes|string|max:100', 'before_id' => 'sometimes|integer|min:1']);
        $user = $request->user();
        $project = (int) $args['application_id'];
        if (! Alerts::projects($user)->where('deleting', false)->find($project)) {
            return Response::error('Application unavailable');
        }
        $mode = \App\Privacy::mcp($project);
        if ($this instanceof ActivityReport) {
            if ($mode !== 'Original') return Response::error('Restricted by privacy policy');
            $options = $request->validate(['cadence'=>'sometimes|in:daily,weekly,monthly']);
            return Response::json(\App\Reports::build($user,$project,$options['cadence'] ?? 'weekly',(bool)($args['compare'] ?? true)));
        }
        if ($mode !== 'Original' && !$this instanceof ArchiveUsage) {
            return ProtectedLogs::read($this,$project,$args,$mode);
        }
        if ($this instanceof EventTimeline) {
            $result = \App\Intelligence::timeline($user, $project, (int) $args['event_id'], (bool) ($args['nearby'] ?? false), true, (bool) ($args['exact'] ?? false));
            return $result === null ? Response::error('Event unavailable') : Response::json($result);
        }
        if ($this instanceof Anomalies) {
            $options = $request->validate(['include_pulse'=>'sometimes|boolean']);
            $report = \App\Intelligence::anomalies($user, $project);
            if ($options['include_pulse'] ?? false) {
                $report['pulse'] = \App\Livewire\Pulse::snapshot($user, $project);
            }

            return Response::json($report);
        }
        if ($this instanceof SecurityTimeline) {
            $filters = $request->validate(['ip'=>'sometimes|string|max:45','account'=>'sometimes|string|max:255','hours'=>'sometimes|integer|min:1|max:168','offset'=>'sometimes|integer|min:0|max:1950']);
            $report = \App\Investigation::report($project, $filters['ip'] ?? '', $filters['account'] ?? '', (int) ($filters['hours'] ?? 24));
            $offset = (int) ($filters['offset'] ?? 0);
            $report['next_offset'] = count($report['rows']) > $offset + 50 ? $offset + 50 : null;
            $report['rows'] = array_slice($report['rows'], $offset, 50);
            return Response::json($report);
        }
        if ($this instanceof ArchiveUsage) {
            return Response::json(['codecs' => \App\Archive::breakdown($project)]);
        }
        if ($this instanceof MonitorHistory) {
            $rules = DB::table('monitors as m')->join('streams as s','s.id','m.stream_id')
                ->where('s.project_id',$project)->where('s.deleting',false)->latest('m.id')->limit(50)
                ->get(['m.id','m.name','m.stream_id','m.kind','m.minutes','m.threshold','m.firing','m.multiplier',
                    'm.escalate_after','m.cooldown','m.mute_from','m.mute_until','m.transitions'])
                ->each(function ($row) {
                    $row->transitions = json_decode($row->transitions ?? '[]', true);
                });
            $options = $request->validate(['include_policy'=>'sometimes|boolean']);
            if (empty($options['include_policy'])) return Response::json($rules);
            return Response::json(['monitors'=>$rules,
                'policy'=>DB::table('projects')->find($project,['digest_minutes','unclaimed_minutes']),
                'maintenance'=>DB::table('alert_windows')->where('project_id',$project)->where('ends','>',now())
                    ->where(fn ($q)=>$q->whereNull('stream_id')->orWhereIn('stream_id',DB::table('streams')->where('project_id',$project)->where('deleting',false)->select('id')))
                    ->orderBy('starts')->limit(50)->get(['stream_id','starts','ends'])]);
        }
        if ($this instanceof Insights) {
            return Response::json(\App\Insights::report($user, $project));
        }
        if ($this instanceof Correlations) {
            return Response::json(['correlations' => \App\Insights::correlations($user, $project, true)]);
        }
        $events = Operations::events($project)->where('s.deleting', false);
        if ($this instanceof Diagnostics) {
            if (!$user->admin && !\App\Access::members()->where('project_id',$project)->where('user_id',$user->id)->whereIn('role',['admin','developer'])->exists()) {
                return Response::error('Forbidden');
            }
            $rows = DB::table('agent_routes as r')->join('streams as s','s.id','r.stream_id')->join('agents as a','a.id','r.agent_id')
                ->where('s.project_id',$project)->where('s.deleting',false)->orderBy('r.id')->limit(50)
                ->get(['a.name as agent','a.seen','s.name as stream','r.source','r.health','r.diagnostics']);
            foreach ($rows as $row) {
                $row->health = json_decode($row->health??'null');
                $row->diagnostics = array_slice(json_decode($row->diagnostics??'{}',true)['events']??[],0,5);
            }
            return Response::json($rows);
        }
        if ($this instanceof Streams) {
            return Response::json(DB::table('streams')->where('project_id', $project)->where('deleting', false)->orderBy('name')->get(['id', 'name', 'preset', 'parser_id', 'retention_hours', 'routing_version', 'ingest_mode', 'api_only', 'agents_only'])
                ->map(function ($row) {
                    $row->source = $row->agents_only ? 'agent' : ($row->api_only ? 'api' : 'both');
                    unset($row->api_only, $row->agents_only);

                    return $row;
                }));
        }
        if ($this instanceof Dashboards) {
            return Response::json(DB::table('explorer_views')->where('project_id', $project)->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('shared', true))->limit(50)->get(['id', 'name', 'shared', 'settings']));
        }
        if ($this instanceof Incidents) {
            return Response::json(DB::table('issues as i')->join('streams as s', 's.id', 'i.stream_id')->join('projects as p', 'p.id', 's.project_id')
                ->where('p.id', $project)->where('s.deleting', false)->whereColumn('i.severity', '>=', 'p.incident_rank')
                ->whereIn('i.status', ['open', 'working', 'waiting'])->orderByDesc('i.id')->limit(50)->get(['i.id', 's.name as stream', 'i.status', 'i.severity', 'i.summary']));
        }
        if ($this instanceof Event) {
            $event = EventDetails::load($events->join('projects as p', 'p.id', 's.project_id'), (int) $args['event_id']);
            if (! $event) {
                return Response::error('Event unavailable');
            }
            $payload = LogParser::clean(json_decode($event->payload, true));
            unset($payload['context']['_raw'],$payload['exception']['trace']);

            $extra=isset($args['context_size']) ? ['neighbors'=>\App\LogWindow::around($project,$event,(int)$args['context_size'],false)] : [];
            return Response::json($extra+['id' => $event->id, 'received' => $event->received, 'stream' => $event->stream, 'level' => $event->level, 'data' => mb_strcut(json_encode($payload, JSON_UNESCAPED_UNICODE), 0, 16000)]);
        }
        if (! Explorer::valid($args['query'] ?? '')) {
            return Response::error('Invalid query');
        }
        Operations::search($events, $args['query'] ?? '');
        if (isset($args['stream_id'])) {
            $events->where('s.id', $args['stream_id']);
        }
        $hours = (int) ($args['hours'] ?? 24);
        $end = now()->toImmutable()->startOfSecond();
        $start = $end->subHours($hours);
        $comparison = [];
        if ($this instanceof Statistics && ($args['compare'] ?? false)) {
            $scoped = (clone $events)->join('projects as p', 'p.id', 's.project_id');
            $comparison = [
                'current' => Operations::dashboardStats((clone $scoped)->whereBetween('e.received', [$start, $end])),
                'previous' => Operations::dashboardStats($scoped->where('e.received', '>=', $start->subHours($hours)->subSecond())->where('e.received', '<', $start)),
            ];
        }
        $events->whereBetween('e.received', [$start, $end]);
        if ($this instanceof GeoDistribution) {
            return Response::json(\App\Geo::distribution($events));
        }
        if ($this instanceof GeoTopCountries || $this instanceof GeoTopAsn) {
            $col = Explorer::column($this instanceof GeoTopAsn ? 'geo.asn' : 'geo.country_code');
            return Response::json($events->whereRaw("$col is not null")->selectRaw("$col as label,count(*) as hits")->groupByRaw($col)->orderByDesc('hits')->orderBy('label')->limit(25)->get());
        }
        if ($this instanceof GeoSearch) {
            $events->whereRaw(Explorer::column('geo.private').' is not null')->select('e.facets');
        }
        if ($this instanceof Statistics) {
            try {
                $col = Explorer::column($args['group_by'] ?? 'level');
            } catch (\InvalidArgumentException) {
                return Response::error('Unknown field');
            }
            $total = (clone $events)->count();

            return Response::json($comparison + ['total' => $total, 'groups' => $events->selectRaw("$col as label, count(*) as hits")->groupByRaw($col)->orderByDesc('hits')->limit(25)->get()]);
        }
        if (isset($args['before_id'])) {
            $events->where('e.id', '<', $args['before_id']);
        }
        $rows = $events->orderByDesc('e.id')->limit(50)->addSelect(['e.id', 'e.received', 's.name as stream', 'e.level', 'e.environment', 'e.http_status', 'e.request_id', 'e.issue_id', DB::raw('coalesce(i.summary,e.message) as message')])->get();
        foreach ($rows as $row) {
            if ($this instanceof GeoSearch) {
                $row->geo = array_filter(json_decode($row->facets,true),fn($key)=>str_starts_with($key,'geo.'),ARRAY_FILTER_USE_KEY);
                unset($row->facets);
            }
            $row->message = mb_substr($row->message,0,500);
        }

        return Response::json($rows);
    }
}
