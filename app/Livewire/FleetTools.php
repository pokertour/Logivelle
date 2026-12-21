<?php

namespace App\Livewire;

use App\AgentSettings;
use App\CollectorAutomation;
use App\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait FleetTools
{
    public array $hosts = [];

    public string $operation = 'template';

    public string $templateName = '';

    public int $copyAgent = 0;

    public int $templateId = 0;

    public string $sourceKind = 'docker';

    public string $pattern = '';

    public int $destination = 0;

    #[Locked]
    public array $preview = [];

    #[Locked]
    public string $signature = '';

    private function fleetAdmin(): void
    {
        abort_unless($this->screen === 'agents' && auth()->user()?->admin, 403);
    }

    public function updated($key): void
    {
        $this->reset('preview', 'signature');
    }

    public function storeTemplate(): void
    {
        $this->fleetAdmin();
        $this->templateName = trim($this->templateName);
        $this->validate(['templateName' => 'required|string|max:80|unique:collector_templates,name', 'copyAgent' => 'required|integer|min:1']);
        $agent = DB::table('agents')->whereNotNull('reported_config')->find($this->copyAgent) ?? abort(404);
        $this->templateId = DB::table('collector_templates')->insertGetId(['name' => $this->templateName, 'settings' => json_encode(AgentSettings::current($agent)['values'], JSON_THROW_ON_ERROR)]);
        Security::record('agent.template.create', 'template:'.$this->templateId);
        $this->reset('templateName', 'preview', 'signature');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function deleteAutomation(string $type, int $id): void
    {
        $this->fleetAdmin();
        $table = match ($type) {
            'rule' => 'collector_rules','template' => 'collector_templates',default => abort(422)
        };
        abort_unless(DB::table($table)->where('id', $id)->delete(), 404);
        Security::record('agent.'.$type.'.delete', $type.':'.$id);
        $this->reset('preview', 'signature', 'templateId');
        $this->dispatch('toast', message: __('Saved'));
    }

    public function planFleet(bool $commit = false): void
    {
        $this->fleetAdmin();
        $this->pattern = trim($this->pattern);
        $this->validate(['hosts' => 'required|array|list|min:1|max:50', 'hosts.*' => 'integer|distinct|min:1',
            'operation' => 'required|in:template,rule,watch,unwatch']);
        if ($this->operation === 'rule') {
            $this->validate(['pattern' => ['required', 'max:128', 'regex:~^[a-zA-Z0-9._/@: *-]+$~D', 'regex:~[a-zA-Z0-9]~'],
                'sourceKind' => 'required|in:docker,journald,file', 'destination' => 'integer|min:1']);
        }
        if ($this->operation === 'template') {
            $this->validate(['templateId' => 'integer|min:1']);
        }
        DB::transaction(function () use ($commit) {
            $rows = DB::table('agents')->whereIn('id', $this->hosts)->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count() === count($this->hosts), 409);
            $values = null;
            if ($this->operation === 'template') {
                $template = DB::table('collector_templates')->lockForUpdate()->find($this->templateId) ?? abort(404);
                $values = json_decode($template->settings, true);
            }
            $plan = [];
            $blocked = false;
            foreach ($rows as $agent) {
                $current = AgentSettings::current($agent);
                $line = ['host' => $agent->name, 'revision' => $current['revision'], 'blocked' => false];
                if ($this->operation === 'template') {
                    $line['diff'] = AgentSettings::diff($current['values'], $values);
                    $line['blocked'] = ! AgentSettings::compatible($agent, $values);
                } elseif ($this->operation === 'rule') {
                    $draft = (object) ['kind' => $this->sourceKind, 'pattern' => $this->pattern, 'stream_id' => $this->destination];
                    $line['blocked'] = ! CollectorAutomation::target($agent, $this->destination) ||
                        DB::table('collector_rules')->where(['agent_id' => $agent->id, 'kind' => $this->sourceKind, 'pattern' => $this->pattern])->exists();
                    $matches = CollectorAutomation::matches($agent, $draft);
                    $line['count'] = count($matches);
                    $line['examples'] = array_column(array_slice($matches, 0, 10), 'name');
                    $line['digest'] = hash('sha256', json_encode($matches));
                } else {
                    $line['watch'] = $agent->docker_watch !== null;
                }
                $blocked = $blocked || $line['blocked'];
                $plan[$agent->id] = $line;
            }
            $hash = hash('sha256', json_encode([$plan, $this->operation, $this->templateId, $this->sourceKind, $this->pattern, $this->destination, $values], JSON_THROW_ON_ERROR));
            if (! $commit) {
                $this->preview = $plan;
                $this->signature = $hash;

                return;
            }
            if ($blocked || ! hash_equals($this->signature, $hash)) {
                throw ValidationException::withMessages(['hosts' => __('Review the current selection again.')]);
            }
            foreach ($rows as $agent) {
                if ($this->operation === 'template') {
                    AgentSettings::publish($agent, $values, 'template');
                } elseif ($this->operation === 'rule') {
                    DB::table('collector_rules')->insert(['agent_id' => $agent->id, 'kind' => $this->sourceKind, 'pattern' => $this->pattern, 'stream_id' => $this->destination]);
                } else {
                    DB::table('agents')->where('id', $agent->id)->update(['docker_watch' => $this->operation === 'watch' ? json_encode(CollectorAutomation::containers($agent)) : null]);
                }
                Security::record('agent.bulk.'.$this->operation, 'agent:'.$agent->id.'/template:'.$this->templateId.'/stream:'.$this->destination);
            }
        }, 3);
        if ($commit) {
            $this->reset('preview','signature','hosts');
            $this->dispatch('toast',message: __('Saved'));
        }
    }
}
