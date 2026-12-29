<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase;

    public function test_oauth_consent_pkce_scope_and_revocation(): void
    {
        $this->withoutVite();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('scopes_supported.0', 'mcp:use');
        $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []];
        $this->postJson('/mcp', $list)->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $admin = User::factory()->create(['admin' => true]);
        $user = User::factory()->create();
        $uri = 'https://client.example/callback';
        $this->actingAs($admin)->post('/admin/security/mcp', ['name' => 'AI', 'redirect' => $uri])->assertRedirect();
        $id = DB::table('oauth_clients')->value('id');
        $this->postJson('/oauth/register', ['redirect_uris' => [$uri]])->assertCreated()->assertJsonPath('client_id', $id);
        $this->postJson('/oauth/register', ['redirect_uris' => ['https://other.example/']])->assertStatus(400);
        $this->actingAs($user)->post('/admin/security/mcp', ['name' => 'Bad', 'redirect' => $uri])->assertForbidden();
        foreach ([1, 2] as $i) {
            DB::table('projects')->insert(['id' => $i, 'name' => 'App'.$i]);
            DB::table('streams')->insert(['id' => $i, 'name' => 'Stream'.$i, 'project_id' => $i, 'digest' => hash('sha256', 'key'.$i)]);
            $this->postJson('/api/v1/events', ['message' => 'Event'.$i, 'level' => 'error'], ['Authorization' => 'Bearer key'.$i])->assertCreated();
        }
        DB::table('members')->insert(['user_id' => $user->id, 'project_id' => 1, 'role' => 'reader']);
        $verifier = bin2hex(random_bytes(32));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = ['client_id' => $id, 'redirect_uri' => $uri, 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'xyz', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256'];
        $this->get('/oauth/authorize?'.http_build_query(['code_challenge_method' => 'plain'] + $query))->assertStatus(400);
        $this->get('/oauth/authorize?'.http_build_query(['resource' => 'https://other.example/mcp'] + $query))->assertStatus(400);
        $this->get('/oauth/authorize?'.http_build_query($query))->assertOk()->assertSee('AI');
        $location = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $args);
        $token = $this->post('/oauth/token', ['client_id' => $id, 'redirect_uri' => $uri, 'code' => $args['code'], 'grant_type' => 'authorization_code', 'code_verifier' => $verifier])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->postJson('/mcp', $list, $headers)->assertOk()->assertSee('search_logs')->assertDontSee('list_sources');
        $call = fn ($name, $arguments, $status = 200) => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => compact('name', 'arguments')], $headers)->assertStatus($status);
        DB::table('events')->update(['request_id'=>'shared-test']);
        foreach ([1,2] as $stream) {
            DB::table('monitors')->insert(['stream_id'=>$stream,'name'=>'Rule'.$stream,'kind'=>'count','threshold'=>1,'minutes'=>5,'level'=>'error','created_at'=>now()]);
        }
        DB::table('events')->where('id',1)->update(['field_ip'=>'192.0.2.1']);
        DB::table('events')->where('id',1)->update(['field_user'=>'demo']);
        $call('activity_report',['application_id'=>1,'cadence'=>'monthly'])->assertSee('App1')->assertDontSee('App2');
        $call('activity_report',['application_id'=>2])->assertSee('Application unavailable');
        $call('security_timeline',['application_id'=>1,'account'=>'other'])->assertDontSee('Event1');
        $call('security_timeline',['application_id'=>1,'account'=>'demo','hours'=>1])->assertSee('Event1');
        $call('security_timeline',['application_id'=>1])->assertSee('Event1')->assertDontSee('Event2');
        $call('security_timeline',['application_id'=>2])->assertSee('Application unavailable');
        $call('archive_usage',['application_id'=>1])->assertSee('codecs')->assertDontSee('destination_id');
        $call('archive_usage',['application_id'=>2])->assertSee('Application unavailable');
        $call('monitor_history',['application_id'=>1,'include_policy'=>true])->assertSee('digest_minutes')->assertDontSee('Rule2');
        $call('monitor_history',['application_id'=>2,'include_policy'=>true])->assertSee('Application unavailable');
        $call('monitor_history',['application_id'=>1])->assertSee('Rule1')->assertDontSee('Rule2');
        $call('monitor_history',['application_id'=>2])->assertSee('Application unavailable');
        $call('log_insights',['application_id'=>1])->assertSee('Event1')->assertDontSee('Event2');
        $call('correlate_requests',['application_id'=>1])->assertSee('correlations')->assertDontSee('Stream2');
        foreach (['log_insights','correlate_requests'] as $name) {
            $call($name,['application_id'=>2])->assertSee('Application unavailable');
        }
        $group = DB::table('access_groups')->insertGetId(['name'=>'Operations']);
        DB::table('access_group_users')->insert(['user_id'=>$user->id,'group_id'=>$group]);
        DB::table('access_group_projects')->insert(['group_id'=>$group,'project_id'=>2,'role'=>'reader']);
        $call('correlate_requests',['application_id'=>1])->assertSee('Stream2')->assertSee('shared-test');
        $call('event_timeline',['application_id'=>1,'event_id'=>1])->assertSee('Stream2')->assertSee('Event2');
        $call('event_timeline',['application_id'=>1,'event_id'=>1,'exact'=>true])->assertSee('first_error_id')->assertSee('Stream2');
        $call('detect_anomalies',['application_id'=>1,'include_pulse'=>true])->assertSee('online')->assertSee('daily_median')->assertSee('signals')->assertDontSee('Stream2');
        DB::table('privacy_settings')->insert(['scope'=>'project:2','project_id'=>2,'settings'=>'{"mcp":"Masked"}']);
        $call('event_timeline',['application_id'=>1,'event_id'=>1])->assertDontSee('Stream2')->assertDontSee('Event2');
        $call('correlate_requests',['application_id'=>1])->assertDontSee('Stream2');
        DB::table('privacy_settings')->where('scope','project:2')->delete();
        DB::table('access_groups')->where('id',$group)->delete();
        $call('event_timeline',['application_id'=>1,'event_id'=>1])->assertDontSee('Stream2');
        $call('event_timeline',['application_id'=>1,'event_id'=>2])->assertSee('Event unavailable');
        $call('event_timeline',['application_id'=>2,'event_id'=>2])->assertSee('Application unavailable');
        $call('detect_anomalies',['application_id'=>2,'include_pulse'=>true])->assertSee('Application unavailable');
        $this->travel(61)->seconds(); // Start a second MCP rate-limit window.
        $call('correlate_requests',['application_id'=>1])->assertDontSee('Stream2');
        DB::table('events')->where('id',1)->update(['facets'=>json_encode(['geo.country_code'=>'SE','geo.asn'=>'AS29518','geo.private'=>'false','context.hidden'=>'privateField'])]);
        foreach (['geo_distribution'=>'SE','geo_top_countries'=>'SE','geo_top_asn'=>'AS29518','geo_search'=>'Event1'] as $tool=>$expected) {
            $call($tool,['application_id'=>1,'query'=>'geo.country_code:SE'])->assertSee($expected)->assertDontSee('privateField');
            $call($tool,['application_id'=>2])->assertSee('Application unavailable');
        }
        $call('search_logs', ['application_id' => 1, 'query' => 'level:error'])->assertSee('Event1')->assertDontSee('Event2');
        $call('get_event', ['application_id'=>1,'event_id'=>1,'context_size'=>5])->assertSee('neighbors')->assertDontSee('Event2');
        $call('get_event', ['application_id' => 1, 'event_id' => 2,'context_size'=>5])->assertDontSee('Event2')->assertSee('Event unavailable');
        $call('log_statistics', ['application_id'=>1,'compare'=>true])->assertSee('previous')->assertSee('current');
        $call('log_statistics', ['application_id'=>2,'compare'=>true])->assertSee('Application unavailable');
        $call('log_statistics', ['application_id' => 2])->assertSee('Application unavailable');
        $call('list_streams', ['application_id' => 1])->assertSee('Stream1')->assertSee('ingest_mode')->assertSee('retention_hours')->assertSee('routing_version')->assertDontSee('definition')->assertDontSee('signing_key')->assertDontSee('Stream2');
        $call('list_streams', ['application_id' => 2])->assertSee('Application unavailable')->assertDontSee('Stream2');
        $call('list_incidents', ['application_id' => 2])->assertSee('Application unavailable');
        DB::table('explorer_views')->insert(['project_id'=>1,'user_id'=>$user->id,'name'=>'Pinned report','settings'=>'{}']);
        $call('list_dashboards', ['application_id'=>1])->assertSee('Pinned report');
        $call('list_dashboards', ['application_id' => 2])->assertSee('Application unavailable');
        $call('get_event', ['application_id' => 1, 'event_id' => 1])->assertSee('Event1');
        DB::table('privacy_settings')->insert(['scope'=>'stream:1','project_id'=>1,'stream_id'=>1,'settings'=>'{"mcp":"Pseudonymized"}']);
        $call('get_event',['application_id'=>1,'event_id'=>1])->assertSee('ip_')->assertDontSee('192.0.2.1')->assertDontSee('Event1');
        $call('search_logs',['application_id'=>1,'query'=>'192.0.2.1'])->assertSee('Restricted by privacy policy');
        $call('log_statistics',['application_id'=>1,'group_by'=>'context.ip'])->assertSee('Restricted by privacy policy');
        $call('activity_report',['application_id'=>1])->assertSee('Restricted by privacy policy');
        $call('security_timeline',['application_id'=>1])->assertSee('Restricted by privacy policy');
        $call('search_logs',['application_id'=>2])->assertSee('Application unavailable');
        DB::table('privacy_settings')->delete();
        $call('log_statistics', ['application_id' => 1])->assertSee('error');
        DB::table('agents')->insert(['name' => 'sensitive-machine', 'digest' => hash('sha256', 'agent-key')]);
        foreach ([1, 2] as $i) {
            DB::table('agent_routes')->insert(['agent_id' => 1, 'stream_id' => $i, 'source' => 'scoped-'.$i, 'diagnostics' => json_encode(['events' => [['code' => 'denied']]])]);
        }
        $call('agent_diagnostics', ['application_id' => 1])->assertSee('Forbidden')->assertDontSee('scoped-1');
        DB::table('members')->update(['role' => 'developer']);
        $call('agent_diagnostics', ['application_id' => 1])->assertSee('scoped-1')->assertSee('denied')->assertDontSee('scoped-2');
        $call('agent_diagnostics', ['application_id' => 2])->assertSee('Application unavailable');
        $call('list_sources', [], 400)->assertDontSee('sensitive-machine');
        $call('list_sources', ['agent_id' => 1], 400)->assertDontSee('buffer_percent');
        DB::table('users')->where('id', $user->id)->update(['admin' => true]);
        auth()->forgetGuards();
        $call('list_sources', [])->assertSee('sensitive-machine');
        $call('list_sources', ['agent_id' => 1])->assertSee('buffer_percent')->assertSee('rollout')->assertSee('buffer')->assertDontSee('digest');
        DB::table('users')->where('id', $user->id)->update(['admin' => false]);
        auth()->forgetGuards();
        $call('list_sources', [], 400)->assertDontSee('sensitive-machine')->assertDontSee('digest');
        DB::table('members')->delete();
        $call('get_event', ['application_id' => 1, 'event_id' => 1])->assertSee('Application unavailable')->assertDontSee('Event1');
        $call('search_logs', ['application_id' => 1])->assertSee('Application unavailable');
        $this->actingAs($user, 'web')->post('/profile/mcp/'.$id)->assertRedirect();
        auth()->forgetGuards();
        $this->postJson('/mcp', $list, $headers)->assertUnauthorized();
    }
}
