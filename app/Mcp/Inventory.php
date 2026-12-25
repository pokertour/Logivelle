<?php

namespace App\Mcp;

use App\AgentSettings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class Inventory extends Tool
{
    protected string $name = 'list_sources';

    protected string $description = 'Instance admins only. List runtime settings and discovered sources on one enrolled agent, or list agent IDs when agent_id is omitted.';

    public function shouldRegister(): bool
    {
        return (bool) auth()->user()?->admin;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['agent_id' => $schema->integer()];
    }

    public function handle(Request $request): Response
    {
        if (! $request->user()->admin) {
            return Response::error('Forbidden');
        }
        if (DB::table('privacy_settings')->get(['settings'])->contains(fn ($row) => in_array(json_decode($row->settings,true)['mcp'] ?? '', ['Masked','Pseudonymized'],true))) {
            return Response::error('Restricted by privacy policy');
        }
        $args = $request->validate(['agent_id' => 'sometimes|integer|min:1']);
        $agents = DB::table('agents');
        if (! isset($args['agent_id'])) {
            return Response::json($agents->get(['id', 'name', 'seen']));
        }
        $agent = $agents->find($args['agent_id'], ['id','cohort','wave','window_start','window_hours','catalog', 'diagnostics', 'inventory', 'desired_config', 'reported_config']);
        if (! $agent) {
            return Response::error('Agent unavailable');
        }

        return Response::json(['rollout'=>array_intersect_key((array)$agent,array_flip(['cohort','wave','window_start','window_hours'])),'buffer'=>\App\Waves::history($agent->id),'diagnostics'=>json_decode($agent->diagnostics??'null'),'configuration' => ['status' => AgentSettings::status($agent), 'desired' => AgentSettings::current($agent), 'reported' => json_decode($agent->reported_config ?? 'null')], 'inventory' => json_decode($agent->inventory ?? '[]'), 'sources' => json_decode($agent->catalog ?? '[]')]);
    }
}
