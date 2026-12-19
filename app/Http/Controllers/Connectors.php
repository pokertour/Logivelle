<?php

namespace App\Http\Controllers;

use App\Security;
use App\Tickets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Connectors
{
    public function index()
    {
        abort_unless(auth()->user()->admin, 403);

        return view('account.tickets', [
            'projects' => DB::table('projects')->orderBy('name')->pluck('name', 'id'),
            'connectors' => DB::table('ticket_connectors')->get(['id', 'project_id', 'driver']),
            'endpoints' => array_filter(config('tickets.endpoints'), [Tickets::class, 'allowed']),
        ]);
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()->admin, 403);
        $data = $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'driver' => ['required', Rule::in(array_keys(Tickets::DRIVERS))],
            'base' => ['required', 'string', Rule::in(config('tickets.endpoints'))],
            'token' => 'required|string|max:2048',
            'target' => ['exclude_unless:driver,github,gitlab', 'required', 'string', 'max:255', $request->driver === 'github' ? 'regex:~^[\w.-]+/[\w.-]+$~D' : 'regex:~^[\w.-]+(?:/[\w.-]+)*$~D'],
            'app_token' => 'exclude_unless:driver,glpi|required|string|max:2048',
            'org_id' => 'exclude_unless:driver,itop|required|integer|min:1',
            'caller_id' => 'exclude_unless:driver,itop|required|integer|min:1',
        ]);
        abort_unless(Tickets::allowed($data['base']), 422);
        DB::table('ticket_connectors')->updateOrInsert(['project_id' => $data['project_id'], 'driver' => $data['driver']], ['settings' => encrypt($data)]);
        Security::record('connector.saved', 'project:'.$data['project_id'].'/'.$data['driver']);

        return back()->with('toast', __('Saved'));
    }

    public function remove(int $id)
    {
        abort_unless(auth()->user()->admin, 403);
        DB::table('ticket_connectors')->where('id', $id)->delete();
        Security::record('connector.removed', 'connector:'.$id);

        return back()->with('toast', __('Saved'));
    }
}
