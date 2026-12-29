<?php

namespace App\Livewire;

use App\LogParser;
use App\NativeRules;
use App\Operations;
use App\Privacy;
use App\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class PrivacyPanel extends Component
{
    #[Locked]
    public int $project = 0;

    public int $stream = 0;

    public array $policy = [];

    public array $locked = [];

    public string $sample = '{"message":"Login failed from 192.0.2.18","context":{"ip":"192.0.2.18","user":"alex","email":"alex@example.org"}}';

    private function check(): void
    {
        abort_unless(auth()->user()->admin || ($this->project && \App\Access::members()->where(['user_id' => auth()->id(), 'project_id' => $this->project, 'role' => 'admin'])->exists()), 403);
        if ($this->project) {
            abort_unless(DB::table('projects')->where('deleting', false)->find($this->project), 404);
        }
        if ($this->stream) {
            abort_unless(DB::table('streams')->where('project_id', $this->project)->where('deleting', false)->find($this->stream), 403);
        }
    }

    public function mount(int $project = 0): void
    {
        $this->project = $project;
        $this->updatedStream();
    }

    public function updatedStream(): void
    {
        $this->check();
        $layers = Privacy::layers($this->project, $this->stream);
        $current = $layers[Privacy::scope($this->project, $this->stream)] ?? [];
        $this->locked = $layers['instance']['locked'] ?? [];
        $this->policy = array_intersect_key($current, Privacy::defaults()) + ($this->project ? array_fill_keys(array_keys(Privacy::OPTIONS), 'Inherit') + ['paths' => ''] : Privacy::defaults());
        $this->resetErrorBag();
    }

    public function profile(string $profile): void
    {
        $this->check();
        abort_if($this->project, 403);
        $this->policy = ($profile === 'private' ? Privacy::PRIVATE_PROFILE : []) + Privacy::defaults();
    }

    private function draft(): array
    {
        $draft = array_intersect_key($this->policy, Privacy::defaults());
        if (! $this->project) {
            $draft['locked'] = $this->locked;
        }
        if (($draft['rules'] ?? '') === 'Inherit') {
            unset($draft['paths']);
        }

        return $draft;
    }

    public function save(): void
    {
        $this->check();
        $rules = ['policy.paths' => ['nullable', 'string', 'max:500', 'not_regex:/context\._/i', 'regex:/^\s*(?:context|tags)\.[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*(?:\s*,\s*(?:context|tags)\.[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*)*\s*$/D'], 'locked.*' => ['string', Rule::in(array_keys(Privacy::OPTIONS))]];
        foreach (Privacy::OPTIONS as $k => $values) {
            $rules['policy.'.$k] = ['required', 'string', Rule::in($this->project ? [...$values, 'Inherit'] : $values)];
        }
        $this->validate($rules);
        $scope = Privacy::scope($this->project, $this->stream);
        $layers = Privacy::layers($this->project, $this->stream);
        $draft = $this->draft();
        if ($this->project) {
            foreach ($layers['instance']['locked'] ?? [] as $name) {
                unset($draft[$name]);
                if ($name === 'rules') {
                    unset($draft['paths']);
                }
            }
        }
        DB::transaction(function () use ($scope, $draft) {
            DB::table('privacy_settings')->updateOrInsert(['scope' => $scope], ['project_id' => $this->project ?: null, 'stream_id' => $this->stream ?: null, 'settings' => json_encode($draft, JSON_THROW_ON_ERROR)]);
            Security::record('privacy.saved', $scope);
        });
        $this->updatedStream();
        $this->dispatch('toast', message: __('Saved'));
    }

    public function render()
    {
        $this->check();
        $layers = Privacy::layers($this->project, $this->stream);
        $scope = Privacy::scope($this->project, $this->stream);
        unset($layers[$scope]);
        $parent = Privacy::resolve($layers, $this->project, $this->stream);
        $layers[Privacy::scope($this->project, $this->stream)] = $this->draft();
        $effective = Privacy::resolve($layers, $this->project, $this->stream);
        $mode = $this->project ? Privacy::mcp($this->project, [$scope => $layers[$scope]]) : $effective['mcp'];
        $projection = [];
        $preview = null;
        $event = json_decode(substr($this->sample, 0, 4096), true, 12);
        if (is_array($event) && is_string($event['message'] ?? null) && is_array($event['context'] ?? [])) {
            $event = LogParser::clean($event);
            $native = $this->stream ? json_decode(DB::table('streams')->where('id', $this->stream)->value('native_rules') ?? 'null', true) : null;
            $columns = $native ? NativeRules::apply($event, $native) : [];
            $privacy = new Privacy($this->project, $effective, 'preview');
            $privacy->apply($event, $columns, $native ?? []);
            $projection = ['level' => in_array($event['level'] ?? null, Operations::LEVELS, true) ? $event['level'] : 'info'];
            foreach (['ip', 'user'] as $kind) {
                $value = $columns['field_'.$kind] ?? null;
                if ($value !== null) {
                    $projection['field_'.$kind] = $mode === 'Masked' ? '[masked]' : $privacy->token('mcp_'.$kind, $value);
                }
            }
            $preview = $event;
        }
        $streams = $this->project ? DB::table('streams')->where('project_id', $this->project)->where('deleting', false)->orderBy('name')->get(['id', 'name']) : [];

        return view('livewire.privacy-panel',compact('parent','mode','projection','effective','preview','streams'));
    }
}
