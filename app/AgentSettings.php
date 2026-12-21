<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AgentSettings
{
    public const DEFAULTS = ['interval' => 15, 'batch' => 50, 'buffer_percent' => 100, 'environment' => '', 'disabled' => [], 'inventories' => []];

    private static function values(array $input): array
    {
        $data = validator($input, [
            'interval' => 'required|integer|between:10,30',
            'batch' => 'required|integer|between:1,50',
            'buffer_percent' => 'required|integer|between:10,100',
            'environment' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._-]{1,80}$/D'],
            'disabled' => 'sometimes|array|list|max:4',
            'disabled.*' => 'string|distinct|in:docker,journald,file,syslog',
            'inventories' => 'sometimes|array|list|max:4',
            'inventories.*' => 'string|distinct|in:docker,journald,file,syslog',
        ])->validate();
        foreach (['interval', 'batch', 'buffer_percent'] as $key) {
            $data[$key] = (int) $data[$key];
        }
        $data['environment'] = $data['environment'] ?? '';

        return $data + self::DEFAULTS;
    }

    public static function report(Request $request): ?string
    {
        if (! $request->has('runtime_settings')) {
            return null;
        }
        $data = validator(['report' => $request->input('runtime_settings')], [
            'report' => 'required|array:revision,values,standby,ceiling,used,rejected,central',
            'report.central' => 'sometimes|boolean',
            'report.revision' => 'required|integer|min:0',
            'report.values' => 'required|array',
            'report.standby' => 'present|array|list|max:4',
            'report.standby.*' => 'string|distinct|in:docker,file,journald,syslog',
            'report.ceiling' => 'required|integer|min:1',
            'report.used' => 'required|integer|min:0',
            'report.rejected' => 'nullable|integer|min:0',
        ])->validate()['report'];
        $data['values'] = self::values($data['values']);

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public static function current(object $agent): array
    {
        return json_decode($agent->desired_config ?? 'null', true) ?? ['revision' => 0, 'values' => self::DEFAULTS];
    }

    public static function status(object $agent): string
    {
        $desired = self::current($agent);
        $report = json_decode($agent->reported_config ?? 'null', true);
        if (! $report) {
            return 'Agent 0.8+ required';
        }
        if (($report['rejected'] ?? null) === $desired['revision']) {
            return 'Rejected';
        }

        return $report['revision'] === $desired['revision'] && $report['values'] == $desired['values'] ? 'Applied' : 'Pending';
    }

    public function save(Request $request, int $agent)
    {
        abort_unless(auth()->user()->admin, 403);
        $request->validate(['revision' => 'required|integer|min:0', 'operation' => 'required|in:save,reset,rollback,restore', 'target' => 'required_if:operation,restore|integer|min:0']);
        DB::transaction(function () use ($agent, $request) {
            $row = DB::table('agents')->lockForUpdate()->find($agent) ?? abort(404);
            $previous = self::current($row);
            $local = json_decode($row->reported_config ?? 'null', true);
            abort_unless($local, 409);
            if ($previous['revision'] !== $request->integer('revision')) {
                throw ValidationException::withMessages(['revision' => __('Settings changed. Refresh before editing.')]);
            }
            $history = $previous['history'] ?? [];
            $values = match ($request->input('operation')) {
                'restore' => collect($history)->firstWhere('revision', $request->integer('target'))['values'] ?? abort(409),
                'reset' => self::DEFAULTS,
                'rollback' => $previous['previous'] ?? abort(409),
                default => self::values($request->all()),
            };
            abort_if(array_diff($values['inventories'], $local['standby']), 422);
            if ($values == $previous['values']) {
                return;
            }
            array_unshift($history, array_intersect_key($previous, array_flip(['revision', 'values', 'updated'])));
            $history = array_slice($history, 0, 20);
            $revision = $previous['revision'] + 1;
            $desired = compact('revision', 'values', 'history') + ['previous' => $previous['values'], 'updated' => now()->toDateTimeString()];
            DB::table('agents')->where('id', $agent)->update(['desired_config' => json_encode($desired, JSON_THROW_ON_ERROR)]);
            Security::record('agent.settings.'.$request->input('operation'), 'agent:'.$agent.'/revision:'.$revision);
        });

        return back()->with('toast', __('Saved for the next sync'));
    }
}
