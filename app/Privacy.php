<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Privacy
{
    const OPTIONS = [
        'ip' => ['Original', 'Masked', 'Pseudonymized', 'Removed'],
        'email' => ['Original', 'Masked', 'Pseudonymized', 'Removed'],
        'user' => ['Original', 'Pseudonymized', 'Removed'],
        'geo' => ['Coordinates', 'City', 'Region', 'Country', 'Disabled'],
        'raw' => ['Keep', 'Discard'],
        'mcp' => ['Original', 'Pseudonymized', 'Masked'],
        'rotation' => ['Disabled', 'Monthly', 'Quarterly', 'Yearly'],
        'rules' => ['Disabled', 'Enabled'],
    ];

    const PRIVATE_PROFILE = ['ip' => 'Pseudonymized', 'email' => 'Pseudonymized', 'user' => 'Pseudonymized', 'geo' => 'Country', 'raw' => 'Discard', 'mcp' => 'Pseudonymized'];

    public static function defaults(): array
    {
        return array_map(fn ($options) => $options[0], self::OPTIONS) + ['paths' => ''];
    }

    public static function scope(int $project, int $stream = 0): string
    {
        return $stream ? "stream:$stream" : ($project ? "project:$project" : 'instance');
    }

    public static function layers(int $project, int $stream = 0): array
    {
        $keys = ['instance'];
        if ($project) {
            $keys[] = self::scope($project);
        }
        if ($stream) {
            $keys[] = self::scope($project, $stream);
        }

        return DB::table('privacy_settings')->whereIn('scope', $keys)->pluck('settings', 'scope')->map(fn ($v) => json_decode($v, true, flags: JSON_THROW_ON_ERROR))->all();
    }

    public static function resolve(array $layers, int $project, int $stream = 0): array
    {
        $instance = $layers['instance'] ?? [];
        $locked = array_intersect_key($instance, array_flip($instance['locked'] ?? []));
        if (isset($locked['rules'])) {
            $locked['paths'] = $instance['paths'] ?? '';
        }
        $settings = self::defaults();
        foreach (['instance', self::scope($project), self::scope($project, $stream)] as $key) {
            $settings = array_replace($settings, array_filter($layers[$key] ?? [], fn ($v) => $v !== 'Inherit'));
        }

        return $locked + $settings;
    }

    public static function mcp(int $project, array $changes = []): string
    {
        $layers = $changes + self::layers($project);
        $mode = self::resolve($layers, $project)['mcp'];
        $streams = DB::table('privacy_settings')->where('project_id', $project)->whereNotNull('stream_id')->pluck('settings', 'scope');
        foreach ($changes as $scope => $draft) {
            if (str_starts_with($scope, 'stream:')) {
                $streams[$scope] = json_encode($draft);
            }
        }
        foreach ($streams as $key => $json) {
            $id = (int) substr($key, 7);
            $layers[$key] = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $candidate = self::resolve($layers, $project, $id)['mcp'];
            if (array_search($candidate, self::OPTIONS['mcp']) > array_search($mode, self::OPTIONS['mcp'])) {
                $mode = $candidate;
            }
        }

        return $mode;
    }

    private string $key;

    public function __construct(int $project, public array $settings, string $domain = 'events')
    {
        $utc = now('UTC');
        $period = match ($settings['rotation']) {
            'Monthly' => $utc->format('Y-m'),'Quarterly' => $utc->year.'Q'.$utc->quarter,'Yearly' => $utc->year,default => 'fixed'
        };
        $this->key = hash_hmac('sha256', "logivelle/privacy/v1/$domain/$project/$period", app('encrypter')->getKey(), true);
    }

    public function token(string $kind, string $value): string
    {
        if ($kind === 'ip' && filter_var($value, FILTER_VALIDATE_IP)) {
            $value = inet_ntop(inet_pton($value));
        }
        if ($kind === 'email') {
            $value = mb_strtolower($value);
        }

        return str_replace('mcp_', '', $kind).'_'.substr(hash_hmac('sha256', $kind."\0".$value, $this->key), 0, 24);
    }

    private function replace(string $kind, string $value): string
    {
        return match ($this->settings[$kind]) {
            'Removed' => '[removed]',
            'Masked' => $kind === 'email' ? '[email]' : (str_contains($value, ':') ? implode(':', str_split(bin2hex(substr(inet_pton($value), 0, 6)), 4)).'::/48' : substr($value, 0, strrpos($value, '.')).'.xxx'),
            'Pseudonymized' => $this->token($kind, $value),
            default => $value
        };
    }

    private function text(string $value): string
    {
        if ($this->settings['email'] !== 'Original') {
            $value = preg_replace_callback('~[^\\s@,;<>"/()=]+@[^\\s@,;<>"/()]+~u', fn ($m) => $this->replace('email', $m[0]), $value) ?? '[removed]';
        }
        if ($this->settings['ip'] !== 'Original') {
            $value = preg_replace_callback('~(?<![0-9])(?:[0-9]{1,3}\\.){3}[0-9]{1,3}(?![0-9])|[a-fA-F0-9:]*:[a-fA-F0-9:]*:[a-fA-F0-9:.]*~', function ($m) {
                $ip = rtrim($m[0], '.');
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $this->replace('ip', $ip).substr($m[0], strlen($ip));
                }
                if (substr_count($ip, ':') >= 3) {
                    return '[redacted]';
                }

                return preg_replace_callback('~(?:[0-9]{1,3}\\.){3}[0-9]{1,3}~', fn ($n) => filter_var($n[0], FILTER_VALIDATE_IP) ? $this->replace('ip', $n[0]) : $n[0], $m[0]) ?? '[removed]';
            }, $value) ?? '[removed]';
        }

        return $value;
    }

    private function walk(array $data, string $prefix, string $userPath): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $path = $prefix === '' ? (string) $k : $prefix.'.'.$k;
            if ($k === '_raw' && $this->settings['raw'] === 'Discard') {
                continue;
            }
            $key = is_string($k) ? $this->text($k) : $k;
            if (is_array($v)) {
                $out[$key] = $this->walk($v, $path, $userPath);
            } elseif (is_scalar($v) && $this->settings['user'] !== 'Original' && ($path === $userPath || preg_match('/^(user|user_?id|username|account|account_id)$/i', (string) $k))) {
                $out[$key] = $this->replace('user', (string) $v);
            } else {
                $out[$key] = is_string($v) ? $this->text($v) : $v;
            }
        }

        return $out;
    }

    public function apply(array &$event, array &$columns, array $rules = []): void
    {
        $s = $this->settings;
        if (isset($event['geo']) && $s['geo'] !== 'Coordinates') {
            $allowed = ['private', 'country_code', 'country'];
            if (in_array($s['geo'], ['Region', 'City'])) {
                $allowed[] = 'region';
            }
            if ($s['geo'] === 'City') {
                $allowed[] = 'city';
            }
            if ($s['geo'] === 'Disabled') {
                unset($event['geo']);
            } else {
                $event['geo'] = array_intersect_key((array) $event['geo'], array_flip($allowed));
            }
        }
        if ($s['rules'] === 'Enabled' && trim($s['paths'] ?? '') !== '') {
            unset($event['context']['_raw']);
            foreach (array_filter(array_map('trim', explode(',', $s['paths']))) as $path) {
                data_forget($event, $path);
                foreach (['user', 'ip', 'category'] as $name) {
                    if (isset($rules[$name]) && str_starts_with($rules[$name].'.', $path.'.')) {
                        unset($columns['field_'.$name]);
                    }
                }
            }
        }
        if ($s['raw'] === 'Discard' || $s['user'] !== 'Original') {
            unset($event['context']['_raw']);
        }
        if ($s['ip'] === 'Original' && $s['email'] === 'Original' && $s['user'] === 'Original') {
            return;
        }
        $event = $this->walk($event, '', $rules['user'] ?? '');
        foreach (['ip', 'user', 'category'] as $name) {
            $key = 'field_'.$name;
            if (! isset($columns[$key])) {
                continue;
            }
            if (($s[$name] ?? null) === 'Removed') {
                unset($columns[$key]);
            } elseif (! empty($rules[$name]) && is_scalar($v = data_get($event, $rules[$name]))) {
                $columns[$key] = mb_substr((string) $v, 0, 255);
            } else {
                $columns[$key] = mb_substr($name === 'user' && $s['user'] !== 'Original' ? $this->replace('user',$columns[$key]) : $this->text($columns[$key]),0,255);
            }
        }
        if (isset($event['environment'])) {
            $event['environment'] = mb_substr($event['environment'],0,80);
        }
    }
}
