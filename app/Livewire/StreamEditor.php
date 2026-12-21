<?php

namespace App\Livewire;

use App\LogParser;
use App\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait StreamEditor
{
    use StreamPolicy;

    #[Locked]
    public ?int $editor = null;

    public string $inputMode = 'both';

    public string $geoPath = '';

    public string $format = 'auto';

    public ?int $retention = null;

    public function closeStream(): void
    {
        $this->editor = null;
        $this->resetValidation();
    }

    public function openStream(int $id = 0): void
    {
        $id ? $this->manage() : $this->edit();
        $this->resetValidation();
        $this->reset('geoPath', 'stream', 'format', 'retention', 'inputMode', 'ingestMode', 'agentsOnly', 'directKey', 'pqKey', 'clientCert', 'sourceNetworks');
        if ($id) {
            $s = $this->streams()->where('deleting', false)->find($id) ?? abort(404);
            $this->geoPath = $s->geo_path ?? '';
            $this->stream = $s->name;
            $this->format = (string) ($s->preset ?? $s->parser_id ?? '');
            $this->retention = $s->retention_hours;
            $this->inputMode = $s->agents_only ? 'agent' : ($s->api_only ? 'api' : 'both');
            $this->ingestMode = $s->ingest_mode;
            $this->directKey = $s->signing_key ?? '';
            $this->pqKey = $s->pq_key ?? '';
            $this->clientCert = $s->client_cert ?? '';
            $this->sourceNetworks = $s->source_networks ?? '';
        }
        $this->editor = $id;
    }

    public function saveStream(): void
    {
        $this->manage();
        abort_if($this->editor === null, 409);
        $this->stream = trim($this->stream);
        $this->validate([
            'stream' => ['required', 'string', 'max:80', Rule::unique('streams', 'name')->where('project_id', $this->project)->ignore($this->editor)],
            'geoPath' => ['nullable','string','max:100',\App\NativeRules::PATH,'not_regex:/^context\._/'],
            'inputMode' => 'required|in:api,agent,both',
            'retention' => 'nullable|integer|min:1|max:87600',
            'format' => ctype_digit($this->format)
                ? [Rule::exists('parsers', 'id')->where('project_id', $this->project)]
                : ['nullable', Rule::in(LogParser::formats())],
        ]);
        $this->agentsOnly = $this->inputMode === 'agent';
        if ($this->agentsOnly || $this->ingestMode === 'standard') {
            $this->reset('directKey', 'pqKey');
        }
        if (! str_ends_with($this->ingestMode, 'strict')) {
            $this->reset('clientCert');
        }
        $data = $this->validatedPolicy() + [
            'name' => $this->stream,
            'geo_path' => $this->geoPath ?: null,
            'api_only' => $this->inputMode === 'api',
            'preset' => ctype_digit($this->format) ? null : ($this->format ?: null),
            'parser_id' => ctype_digit($this->format) ? (int) $this->format : null,
            'retention_hours' => $this->retention,
        ];
        if ($this->agentsOnly) {
            $data += ['digest' => null, 'key_expires_at' => null];
        }
        $id = DB::transaction(function () use ($data) {
            abort_unless(DB::table('projects')->where('deleting', false)->lockForUpdate()->find($this->project), 409);
            if ($this->editor) {
                $id = $this->editor;
                $this->streams()->where('deleting', false)->lockForUpdate()->find($id) ?? abort(404);
                if ($data['api_only'] && DB::table('agent_routes')->where('stream_id', $id)->exists()) {
                    throw ValidationException::withMessages(['inputMode' => __('Detach agent routes before switching to API only.')]);
                }
                $this->streams()->where('id', $id)->update($data);
            } else {
                $id = DB::table('streams')->insertGetId($data + ['project_id' => $this->project]);
                Security::record('stream.created', 'project:'.$this->project);
            }
            Security::record('stream.ingestion_policy', 'stream:'.$id);

            return $id;
        });
        if (! $this->editor) {
            $this->redirect('/'.$this->project.'/integrations/'.$id, navigate: true);
        }
        $this->editor = null;
        $this->dispatch('toast', message: __('Saved'));
    }
}
