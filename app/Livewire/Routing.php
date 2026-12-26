<?php

namespace App\Livewire;

use App\LogParser;
use App\NativeRules;
use App\Privacy;
use App\Security;
use App\StreamRouting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Routing extends Component
{
    use ToastErrors;

    #[Locked]
    public int $project;

    #[Locked]
    public int $version = 0;

    #[Locked]
    public int $source = 0;

    #[Locked]
    public int $layout = 0;

    public array $rules = [];

    public string $sample = '';

    public bool $native = false;

    public string $name = '';

    public function mount(int $project): void
    {
        $this->project = $project;
        $first = $this->streams()->orderBy('id')->value('id');
        if ($first) {
            $this->select(request()->integer('source') ?: $first);
        }
    }

    private function streams()
    {
        abort_unless(auth()->user()->admin || DB::table('members')->where(['user_id' => auth()->id(), 'project_id' => $this->project, 'role' => 'admin'])->exists(), 403);
        abort_unless(DB::table('projects')->where('deleting', false)->find($this->project), 404);

        return DB::table('streams')->where('project_id', $this->project)->where('deleting', false);
    }

    public function select(int $id): void
    {
        $source = $this->streams()->find($id) ?? abort(404);
        $this->source = $id;
        $this->version = $source->routing_version;
        $this->reset('sample', 'rules');
        if ($this->version) {
            $this->loadVersion($this->version);
        }
    }

    public function loadVersion(int $version): void
    {
        $source = $this->streams()->find($this->source) ?? abort(404);
        $row = StreamRouting::revision($source, $version)->first() ?? abort(404);
        $this->layout++;
        $this->rules = decrypt($row->definition);
    }

    public function createTarget(): void
    {
        $this->streams();
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'max:80', Rule::unique('streams', 'name')->where('project_id', $this->project)]]);
        $id = DB::table('streams')->insertGetId(['project_id' => $this->project, 'name' => $this->name, 'preset' => 'auto']);
        if (! $this->source) {
            $this->select($id);
        }
        Security::record('stream.created', 'project:'.$this->project);
        $this->reset('name');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function add(): void
    {
        if (count($this->rules) < 16) {
            $this->rules[] = ['target' => '', 'copy' => false, 'mode' => 'all', 'conditions' => [['field' => 'level', 'op' => 'min', 'value' => 'error']]];
        }
    }

    public function condition(int $i): void
    {
        if (isset($this->rules[$i]) && count($this->rules[$i]['conditions']) < 5) {
            $this->rules[$i]['conditions'][] = ['field' => 'message', 'op' => 'contains', 'value' => ''];
        }
    }

    public function remove(int $i, ?int $j = null): void
    {
        $this->layout++;
        if ($j === null) {
            array_splice($this->rules, $i, 1);
        } elseif (count($this->rules[$i]['conditions']) > 1) {
            array_splice($this->rules[$i]['conditions'], $j, 1);
        }
    }

    public function move(int $from, int $to): void
    {
        if (isset($this->rules[$from],$this->rules[$to])) {
            $this->layout++;
            $item = array_splice($this->rules, $from, 1);
            array_splice($this->rules, $to, 0, $item);
        }
    }

    private function checked(object $source): array
    {
        $targets = StreamRouting::targets($source)->pluck('id')->all();
        $rules = validator(['rules' => $this->rules], [
            'rules' => 'array|list|max:16',
            'rules.*' => 'array:target,mode,copy,conditions',
            'rules.*.target' => ['required', 'integer', Rule::in($targets)],
            'rules.*.mode' => 'required|in:all,any',
            'rules.*.copy' => 'required|boolean',
            'rules.*.conditions' => 'required|array|list|max:5',
            'rules.*.conditions.*' => 'array:field,op,value',
            'rules.*.conditions.*.field' => ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+){0,8}$/D'],
            'rules.*.conditions.*.op' => 'required|in:is,contains,regex,min',
            'rules.*.conditions.*.value' => 'required|string|max:200',
        ])->validate()['rules'];
        foreach ($rules as $rule) {
            foreach ($rule['conditions'] as $c) {
                if (($c['op'] === 'regex' && @preg_match(LogParser::expression($c['value']), '') === false)
                    || ($c['op'] === 'min' && ($c['field'] !== 'level' || ! in_array($c['value'], NativeRules::LEVELS, true)))) {
                    throw ValidationException::withMessages(['rules' => __('Check the expression or minimum severity.')]);
                }
            }
        }

        return $rules;
    }

    public function save(): void
    {
        $version = DB::transaction(function () {
            $source = $this->streams()->lockForUpdate()->find($this->source) ?? abort(404);
            if ($source->routing_version != $this->version) {
                throw ValidationException::withMessages(['rules' => __('Rules changed. Reload before saving.')]);
            }
            $rules = $this->checked($source);
            $version = $this->version + 1;
            DB::table('routing_versions')->insert(['stream_id' => $source->id, 'version' => $version, 'created_at' => now(),
                'definition' => encrypt($rules), 'hits' => json_encode(array_fill(0, count($rules), 0) + ['fallback' => 0])]);
            $this->streams()->where('id', $source->id)->update(['routing_version' => $version]);
            Security::record('routing.saved', 'stream:'.$source->id);

            return $version;
        });
        $this->version = $version;
        $this->resetValidation();
        $this->dispatch('toast', message: __('Saved'));
    }

    private function preview($source, $targets): array
    {
        if (! $source || ! trim($this->sample)) {
            return [];
        }
        try {
            $rules = $this->checked($source);
            validator(['sample' => $this->sample], ['sample' => 'max:12000'])->validate();
            $config = LogParser::configuration($source);
            $privacy = new Privacy($this->project, Privacy::resolve(Privacy::layers($this->project, $source->id), $this->project, $source->id));
            $out = [];
            foreach (array_slice(preg_split('/\R/', trim($this->sample)), 0, 5) as $line) {
                $event = $this->native ? json_decode($line, true) : LogParser::parse($line, $config);
                if (! $event && ! $this->native) {
                    $out[] = __('Excluded');

                    continue;
                }
                if (! is_array($event) || ! is_string($event['message'] ?? null) || ! in_array($event['level'] ?? null, NativeRules::LEVELS, true)) {
                    return [__('Invalid event')];
                }
                $event = LogParser::clean($event);
                $native = $this->native && $source->native_rules ? json_decode($source->native_rules, true) : [];
                $columns = $native ? NativeRules::apply($event, $native) : [];
                $privacy->apply($event, $columns, $native);
                $i = StreamRouting::first($event, $rules);
                $out[] = $i === null ? $source->name : '#'.($i + 1).' → '.$targets[$rules[$i]['target']].($rules[$i]['copy'] ? ' + '.$source->name : '');
            }

            return $out;
        } catch (ValidationException $e) {
            return [$e->validator->errors()->first()];
        }
    }

    public function render()
    {
        $streams = $this->streams()->orderBy('name')->get()->keyBy('id');
        $input = $streams->get($this->source);
        $targets = $input ? StreamRouting::targets($input)->orderBy('name')->pluck('name', 'id') : collect();
        $history = DB::table('routing_versions')->where('stream_id', $this->source)->orderByDesc('version')->limit(20)->get();
        $preview = $this->preview($input,$targets);

        return view('livewire.routing',compact('streams','input','targets','history','preview'));
    }
}
