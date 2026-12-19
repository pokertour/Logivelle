<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Tickets
{
    public const DRIVERS = ['github' => 'GitHub', 'gitlab' => 'GitLab', 'glpi' => 'GLPI', 'itop' => 'iTop', 'webhook' => 'Webhook'];

    public static function allowed(string $base): bool
    {
        return in_array($base, config('tickets.endpoints'), true) && filter_var($base, FILTER_VALIDATE_URL)
            && str_starts_with($base, 'https://') && ! parse_url($base, PHP_URL_USER)
            && ! str_contains($base, '?') && ! str_contains($base, '#');
    }

    public static function destinations(int $project)
    {
        return DB::table('ticket_connectors')->where('project_id', $project)->get()
            ->mapWithKeys(function ($connector) {
                $settings = decrypt($connector->settings);
                $label = self::DRIVERS[$connector->driver].' · '.parse_url($settings['base'], PHP_URL_HOST);
                if (isset($settings['target'])) {
                    $label .= '/'.$settings['target'];
                }

                return [$connector->driver => ['label' => $label, 'revision' => hash('sha256', $connector->settings)]];
            });
    }

    public static function open($issue, string $driver, string $revision): bool
    {
        $connector = DB::table('ticket_connectors')->where(['project_id' => $issue->project_id, 'driver' => $driver])->first() ?? abort(404);
        abort_unless(hash_equals(hash('sha256', $connector->settings), $revision), 409);
        $config = decrypt($connector->settings);
        abort_unless(self::allowed($config['base']), 403);
        $key = ['issue_id' => $issue->id, 'driver' => $driver];
        if (! DB::table('incident_tickets')->insertOrIgnore($key + ['state' => 'pending', 'created_at' => now()])) {
            return false;
        }
        $title = 'Logivelle #'.$issue->id.' · '.$issue->level;
        $body = $title."\n".rtrim(config('app.url'), '/').'/'.$issue->project_id.'?incident='.$issue->id;
        try {
            [$reference,$url] = self::create($driver, $config, $title, $body, $issue->id);
            if (! is_scalar($reference) || ! preg_match('/^[a-zA-Z0-9._-]{1,100}$/D', (string) $reference)) {
                throw new RuntimeException;
            }
            if (! is_string($url) || ! str_starts_with($url, 'https://') || ! filter_var($url, FILTER_VALIDATE_URL)
                || parse_url($url, PHP_URL_USER) || ! in_array(parse_url($url, PHP_URL_HOST), [parse_url($config['base'], PHP_URL_HOST), $driver === 'github' ? 'github.com' : ''], true)) {
                $url = null;
            }
        } catch (\Throwable) {
            DB::table('incident_tickets')->where($key)->update(['state' => 'uncertain']);
            Incidents::history($issue->id, 'uncertain', self::DRIVERS[$driver], auth()->id());

            return false;
        }
        DB::table('incident_tickets')->where($key)->update(compact('reference', 'url') + ['state' => 'created']);
        Incidents::history($issue->id, 'ticket', self::DRIVERS[$driver].' #'.$reference, auth()->id());
        Security::record('ticket.created', 'incident:'.$issue->id.'/'.$driver);

        return true;
    }

    private static function create(string $driver, array $config, string $title, string $body, int $id): array
    {
        $base = $config['base'];
        $token = $config['token'];
        $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10);
        if ($driver === 'github') {
            $data = $client->withToken($token)->withUserAgent('Logivelle')->post($base.'/repos/'.$config['target'].'/issues', compact('title', 'body'))->throw()->json();

            return [$data['number'], $data['html_url'] ?? null];
        }
        if ($driver === 'gitlab') {
            $data = $client->withHeaders(['PRIVATE-TOKEN' => $token])->post($base.'/api/v4/projects/'.rawurlencode($config['target']).'/issues', ['title' => $title, 'description' => $body])->throw()->json();

            return [$data['iid'], $data['web_url'] ?? null];
        }
        if ($driver === 'glpi') {
            $api = $base.'/apirest.php';
            $client->withHeaders(['App-Token' => $config['app_token']]);
            $session = (clone $client)->withToken($token, 'user_token')->get($api.'/initSession')->throw()->json('session_token');
            if (! $session) {
                throw new RuntimeException;
            }
            $client->withHeaders(['Session-Token' => $session]);
            try {
                $number = $client->post($api.'/Ticket', ['input' => ['name' => $title, 'content' => $body, 'type' => 1]])->throw()->json('id');

                return [$number, $base.'/front/ticket.form.php?id='.$number];
            } finally {
                try {
                    $client->get($api.'/killSession');
                } catch (\Throwable) {
                }
            }
        }
        if ($driver === 'itop') {
            $payload = ['operation' => 'core/create', 'class' => 'Incident', 'comment' => 'Logivelle', 'output_fields' => 'ref',
                'fields' => ['org_id' => (int) $config['org_id'], 'caller_id' => (int) $config['caller_id'], 'title' => $title, 'description' => $body, 'impact' => '3', 'urgency' => '3']];
            $data = $client->asForm()->post($base.'/webservices/rest.php?version=1.3', ['auth_token' => $token, 'json_data' => json_encode($payload, JSON_THROW_ON_ERROR)])->throw()->json();
            $item = collect($data['objects'] ?? [])->first();
            if (($data['code'] ?? -1) != 0 || ($item['code'] ?? -1) != 0 || empty($item['key'])) {
                throw new RuntimeException;
            }

            return [$item['fields']['ref'] ?? $item['key'], $base.'/pages/UI.php?operation=details&class=Incident&id='.(int) $item['key']];
        }
        $data = $client->withToken($token)->withHeaders(['Idempotency-Key' => 'logivelle-'.$id])
            ->post($base,['incident_id' => $id, 'title' => $title, 'description' => $body])->throw()->json();

        return [$data['id'], $data['url'] ?? null];
    }
}
