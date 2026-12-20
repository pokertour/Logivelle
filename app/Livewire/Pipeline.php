<?php

namespace App\Livewire;

use App\Alerts;
use App\Archive;
use App\LogParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Pipeline extends Component
{
    use ToastErrors;

    #[Locked]
    public int $project;

    #[Locked]
    public ?int $editing = null;

    public string $name = '';

    public string $sample = '';

    public string $transfer = '';

    public string $driver = 'path';

    public string $destinationName = '';

    public string $folder = '';

    public string $username = '';

    public string $bucket = '';

    public string $region = '';

    public string $host = '';

    public ?string $parser = null;

    public ?int $hours = null;

    public ?int $stream = null;

    public ?int $target = null;

    public array $definition = ['kind' => 'laravel', 'pattern' => '', 'level' => 'info', 'failure' => 'reject', 'raw' => true, 'multiline' => false, 'timezone' => 'UTC', 'date_format' => 'Y-m-d H:i:s', 'exclude' => '', 'mask' => '', 'message_path' => '', 'level_path' => ''];

    #[Locked]
    public bool $storage = false;

    public function mount(int $project, bool $storage = false)
    {
        $this->project = $project;
        $this->storage = $storage;
        $app = $this->application();
        if ($storage) {
            abort_unless(auth()->user()->admin, 403);
            $this->target = $app->destination_id;
            return;
        }
        $this->stream = request()->integer('source')
            ? ($this->query('streams')->find(request()->integer('source'))?->id ?? abort(404))
            : $this->query('streams')->value('id');
        $this->updatedStream();
        if ($this->admin() && request()->integer('example')) {
            if (ctype_digit((string) $this->parser)) {
                $this->edit((int) $this->parser);
            }
            $this->examples(request()->integer('example'));
        }
    }

    private function application()
    {
        return Alerts::projects(auth()->user())->find($this->project) ?? abort(403);
    }

    private function admin(): bool
    {
        return auth()->user()->admin || $this->query('members')->where('user_id', auth()->id())->value('role') === 'admin';
    }

    private function guard()
    {
        abort_unless($this->admin(), 403);
    }

    private function query($table)
    {
        return DB::table($table)->where('project_id', $this->project);
    }

    public array $native = \App\NativeRules::EMPTY_RULES;

    public function editNative(string $group, ?int $remove = null): void
    {
        $this->guard();
        abort_unless(in_array($group, ['masks', 'conditions'], true), 422);
        if ($remove !== null) {
            array_splice($this->native[$group], $remove, 1);
        } elseif (count($this->native[$group]) < ($group === 'masks' ? 20 : 10)) {
            $this->native[$group][] = $group === 'masks' ? '' : ['path'=>'','equals'=>'','level'=>'warning'];
        }
    }

    public function saveNative(): void
    {
        $this->guard();
        $path = ['string', 'max:150', \App\NativeRules::PATH];
        $this->validate([
            'native'=>'required|array:ip,user,category,masks,conditions|required_array_keys:masks,conditions',
            'native.ip'=>['nullable', ...$path],
            'native.user'=>['nullable', ...$path],
            'native.category'=>['nullable', ...$path],
            'native.masks'=>'array|list|max:20',
            'native.masks.*'=>['required', ...$path],
            'native.conditions'=>'array|list|max:10',
            'native.conditions.*'=>'array:path,equals,level',
            'native.conditions.*.path'=>['required', ...$path],
            'native.conditions.*.equals'=>'required|string|max:255',
            'native.conditions.*.level'=>['required', \Illuminate\Validation\Rule::in(\App\NativeRules::LEVELS)],
        ]);
        $this->query('streams')->find($this->stream) ?? abort(403);
        $this->query('streams')->where('id',$this->stream)->update(['native_rules'=>json_encode($this->native, JSON_THROW_ON_ERROR)]);
        $this->dispatch('toast', message: __('Saved'));
    }

    public string $ingestMode = 'standard';
    public bool $agentsOnly = false;
    public string $sourceNetworks = '';
    public string $pqKey = '';
    public string $directKey = '';
    public string $clientCert = '';

    public function saveIngestion(): void
    {
        $this->guard();
        $row = $this->query('streams')->find($this->stream) ?? abort(404);
        $hex = ['nullable','regex:/\A(?!0{64})[a-f0-9]{64}\z/'];
        $this->validate([
            'ingestMode'=>'required|in:standard,signed,strict,hybrid,hybrid_strict',
            'directKey'=>[Rule::requiredIf(!$this->agentsOnly && $this->ingestMode !== 'standard'), ...$hex],
            'clientCert'=>['required_if:ingestMode,strict,hybrid_strict', ...$hex],
            'sourceNetworks'=>'max:2048',
        ]);
        $hybrid = in_array($this->ingestMode,['hybrid','hybrid_strict'],true);
        if ($hybrid && !\App\HybridSignature::available()) {
            throw ValidationException::withMessages(['pqKey'=>__('OpenSSL 3.5+ required')]);
        }
        if ($hybrid && !$this->agentsOnly && !\App\HybridSignature::validKey($this->pqKey)) {
            throw ValidationException::withMessages(['pqKey'=>__('Invalid ML-DSA-65 public key')]);
        }
        $nets = preg_split('/[,\s]+/',trim($this->sourceNetworks),-1,PREG_SPLIT_NO_EMPTY);
        foreach ($nets as $net) {
            [$ip,$bits] = array_pad(explode('/',$net,2),2,null);
            if (!filter_var($ip,FILTER_VALIDATE_IP) || ($bits !== null && (!ctype_digit($bits) || (int)$bits > (str_contains($ip,':') ? 128 : 32) || (string)(int)$bits !== $bits))) {
                throw ValidationException::withMessages(['sourceNetworks'=>__('Invalid IP address or CIDR range')]);
            }
        }
        $this->query('streams')->where('id',$row->id)->update([
            'ingest_mode'=>$this->ingestMode,'agents_only'=>$this->agentsOnly,'source_networks'=>implode(',',$nets) ?: null,
            'signing_key'=>$this->agentsOnly ? null : ($this->directKey ?: null),
            'pq_key'=>$hybrid && !$this->agentsOnly ? $this->pqKey : null,
            'client_cert'=>in_array($this->ingestMode,['strict','hybrid_strict'],true) ? $this->clientCert : null,
        ]);
        \App\Security::record('stream.ingestion_policy','stream:'.$row->id);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function updatedStream()
    {
        $this->application();
        $stream = $this->query('streams')->find($this->stream);
        $this->native = $this->admin() && $stream?->native_rules ? json_decode($stream->native_rules,true) : \App\NativeRules::EMPTY_RULES;
        $this->parser = $stream?->preset ?? $stream?->parser_id;
        $this->sample = '';
        $this->hours = $stream?->retention_hours;
        if ($this->admin()) {
            $this->ingestMode = $stream?->ingest_mode ?? 'standard';
            $this->agentsOnly = (bool)$stream?->agents_only;
            $this->sourceNetworks = $stream?->source_networks ?? '';
            $this->pqKey = $stream?->pq_key ?? '';
            $this->directKey = $stream?->signing_key ?? '';
            $this->clientCert = $stream?->client_cert ?? '';
        }
    }

    public function assign()
    {
        $this->guard();
        $this->validate(['hours' => 'nullable|integer|min:1|max:87600', 'stream' => 'required|integer']);
        $preset = null;
        $custom = null;
        if ($this->parser !== null && $this->parser !== '') {
            if (ctype_digit($this->parser)) {
                $custom = $this->query('parsers')->find($this->parser)?->id ?? abort(403);
            } else {
                abort_unless(in_array($this->parser, LogParser::formats(), true), 422);
                $preset = $this->parser;
            }
        }
        $this->query('streams')->find($this->stream) ?? abort(403);
        $this->query('streams')->where('id', $this->stream)->update([
            'preset' => $preset, 'parser_id' => $custom, 'retention_hours' => $this->hours,
        ]);
        $this->dispatch('toast', message: __('Saved'));
    }

    private function validatedDefinition(): array
    {
        $d = $this->validate([
            'definition' => 'array:kind,pattern,level,failure,raw,multiline,timezone,date_format,exclude,mask,message_path,level_path',
            'definition.kind' => ['required', Rule::in(array_keys(LogParser::PRESETS))],
            'definition.pattern' => 'nullable|string|max:1024', 'definition.exclude' => 'nullable|string|max:1024', 'definition.mask' => 'nullable|string|max:1024',
            'definition.level' => ['required', Rule::in(LogParser::LEVELS)], 'definition.failure' => 'required|in:reject,keep', 'definition.raw' => 'boolean', 'definition.multiline' => 'boolean',
            'definition.timezone' => 'required|timezone', 'definition.date_format' => 'nullable|string|max:80', 'definition.message_path' => 'nullable|string|max:100', 'definition.level_path' => 'nullable|string|max:100',
        ])['definition'];
        foreach (['message_path', 'level_path'] as $field) {
            if (empty($d[$field])) {
                unset($d[$field]);
            } elseif (! preg_match('/^[a-zA-Z0-9_.-]+$/D', $d[$field])) {
                throw ValidationException::withMessages([$field => __('Invalid field path.')]);
            }
        }
        LogParser::check($d);

        return $d;
    }

    public function saveParser()
    {
        $this->guard();
        $this->validate(['name' => ['required', 'string', 'max:80', Rule::unique('parsers', 'name')->where('project_id', $this->project)->ignore($this->editing)]]);
        $json = json_encode($this->validatedDefinition(), JSON_THROW_ON_ERROR);
        $this->editing = DB::transaction(function () use ($json) {
            $data = ['name' => $this->name, 'definition' => $json, 'project_id' => $this->project];
            if ($this->editing) {
                $id = $this->editing;
                abort_unless($this->query('parsers')->find($id), 403);
                $this->query('parsers')->where('id', $id)->update($data);
            } else {
                $id = DB::table('parsers')->insertGetId($data);
            }
            DB::table('parser_versions')->insert(['parser_id' => $id, 'definition' => $json, 'created_at' => now()]);

            return $id;
        });
        \App\Security::record('parser.saved', 'project:'.$this->project);
        $this->transfer = json_encode($this->definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $this->dispatch('toast', message: __('Saved'));
    }

    public function edit(int $id, ?int $version = null)
    {
        $this->guard();
        $p = $this->query('parsers')->find($id) ?? abort(403);
        $definition = $version ? (DB::table('parser_versions')->where('parser_id', $id)->find($version) ?? abort(404))->definition : $p->definition;
        $this->reset('definition', 'sample');
        $this->editing = $id;
        $this->name = $p->name;
        $this->definition = array_replace($this->definition, json_decode($definition, true));
        $this->transfer = json_encode($this->definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function freshParser()
    {
        $this->guard();
        $this->reset('definition', 'editing', 'name', 'sample', 'transfer');
        $this->resetValidation();
    }

    public function import()
    {
        $this->guard();
        $this->validate(['transfer' => 'required|json|max:8192']);
        $data = json_decode($this->transfer, true);
        if (! is_array($data)) {
            $this->reportError('transfer', __('Invalid definition.'));

            return;
        }
        $this->reset('definition', 'editing', 'name');
        $this->definition = array_replace($this->definition, $data);
        $this->validatedDefinition();
    }

    public function activate()
    {
        abort_unless(auth()->user()->admin, 403);
        $this->application();
        if ($this->target !== null) {
            abort_unless($this->query('destinations')->find($this->target), 403);
        }
        DB::table('projects')->where('id', $this->project)->update(['destination_id' => $this->target]);
        \App\Security::record('storage.changed', 'project:'.$this->project.'/destination:'.($this->target ?? 'database'));
        $this->dispatch('toast', message: __('Saved'));
    }

    public function destination(string $password)
    {
        abort_unless(auth()->user()->admin, 403);
        $this->application();
        $this->validate(['destinationName' => ['required', 'max:80', Rule::unique('destinations', 'name')->where('project_id', $this->project)], 'driver' => 'required|in:s3,path,nfs,ftp,ftps']);
        if ($this->driver === 's3') {
            $this->validate(['region' => ['required', 'regex:/^[a-z0-9-]{2,40}$/D'], 'bucket' => ['required', 'regex:/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D']]);
            $options = ['region' => $this->region, 'bucket' => $this->bucket];
        } else {
            $this->validate(['folder' => ['required', 'max:255', 'regex:~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D']]);
            $options = ['folder' => $this->folder, 'host' => $this->host];
        }
        if (in_array($this->driver, ['ftp', 'ftps', 's3'])) {
            $this->validate(['username' => 'required|max:256']);
            validator(compact('password'), ['password' => 'required|string|max:2048'])->validate();
            $options += ['username' => $this->username, 'password' => $password];
        }
        try {
            Archive::probe($this->driver, $options);
        } catch (\Throwable) {
            $this->reportError('driver', __('Storage test failed. Check access, path and server configuration.'));

            return;
        }
        $this->target = DB::table('destinations')->insertGetId(['project_id' => $this->project, 'name' => $this->destinationName, 'driver' => $this->driver, 'settings' => encrypt($options)]);
        $this->activate();
        $this->reset('destinationName', 'folder', 'host', 'username', 'region', 'bucket');
    }

    public function examples(?int $eventId = null, int $limit = 10): void
    {
        $this->guard();
        abort_unless($this->query('streams')->find($this->stream), 403);
        $events = DB::table('events as e')->join('issues as i', 'e.issue_id', '=', 'i.id')
            ->where('i.stream_id', $this->stream)->when($eventId, fn ($q) => $q->where('e.id', $eventId))
            ->orderByDesc('e.id')->limit(min(20, max(1, $limit)))->get(['e.*', 'i.stream_id']);
        $lines = [];
        foreach ($events as $event) {
            try {
                $data = json_decode(Archive::payload($event), true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                $this->reportError('sample', __('Archive unavailable.'));
                return;
            }
            $raw = $data['context']['_raw'] ?? null;
            $lines[] = is_string($raw) ? $raw : ($data['message'] ?? $event->message);
        }
        if (! $lines || strlen(implode("\n", $lines)) > 65536) {
            $this->reportError('sample', __('No examples or sample too large. Select one log.'));
            return;
        }
        if (! $this->editing) {
            if ($this->parser === 'auto') {
                $votes = array_count_values(array_map(fn ($line) => LogParser::detect($line)[0], $lines));
                arsort($votes);
                $this->definition['kind'] = array_key_first($votes);
            } elseif (in_array($this->parser, LogParser::formats(), true)) {
                $this->definition['kind'] = $this->parser;
            }
        }
        $this->sample = implode("\n", $lines);
    }

    public function render()
    {
        $app = $this->application();
        if ($this->storage) {
            abort_unless(auth()->user()->admin, 403);
            $targets = $this->query('destinations')->get(['id', 'name', 'driver']);
            return view('livewire.storage', compact('app', 'targets'));
        }
        $admin = $this->admin();
        $streams = $this->query('streams')->get(['id', 'name', 'parser_id', 'preset', 'retention_hours']);
        $usage = \App\Operations::events($this->project)->groupBy('i.stream_id')
            ->selectRaw("i.stream_id, sum(case when e.parse_state in ('matched','unmatched') then 1 else 0 end) as text_count, sum(case when e.parse_state='native' then 1 else 0 end) as structured")
            ->get()->keyBy('stream_id');
        $parsers = $this->query('parsers')->get(['id', 'name'])->keyBy('id');
        $versions = $this->editing && $admin ? DB::table('parser_versions')->where('parser_id', $this->editing)->latest('id')->get(['id', 'created_at']) : [];
        $recent = $admin && $streams->contains('id', $this->stream)
            ? DB::table('events as e')->join('issues as i', 'e.issue_id', '=', 'i.id')
                ->where('i.stream_id', $this->stream)->orderByDesc('e.id')->limit(20)
                ->get(['e.id', 'e.received', 'e.level', 'e.parse_state']) : collect();
        $drift = $recent->count() === 20 && $recent->take(5)->where('parse_state', 'unmatched')->count() >= 4
            && $recent->slice(5)->where('parse_state', 'matched')->count() >= 12;
        $preview = null;
        if ($admin && $this->sample !== '') {
            try {
                $preview = \App\ParserPreview::inspect($this->sample, $this->validatedDefinition());
            } catch (ValidationException $e) {
                $preview = $e->getMessage();
            }
        }
        $stats = Archive::stats($this->project);

        return view('livewire.pipeline',compact('usage','drift','recent','stats','app','streams','parsers','versions','preview','admin'));
    }
}
