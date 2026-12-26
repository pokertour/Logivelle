<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Investigation
{
    public const TYPES = ['Possible brute force', 'Impossible travel', 'Watchlist match', 'Success after failures', 'Multiple accounts targeted', 'High-risk IP', 'Possible HTTP scan'];

    public static function normalize(string $kind, string $input): ?string
    {
        $value = strtoupper(trim($input));

        return match ($kind) {
            'ip' => filter_var($value, FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($value)) : (preg_match('/^IP_[0-9A-F]{24}$/D', $value) ? strtolower($value) : null),
            'country' => preg_match('/^[A-Z]{2}$/D', $value) ? $value : null,
            'asn' => preg_match('/^(?:AS)?([1-9][0-9]{0,9})$/D', $value, $m) && (int) $m[1] <= 4294967295 ? 'AS'.$m[1] : null,
            default => null,
        };
    }

    private static function point(array $fields): ?array
    {
        $lat = $fields['geo.latitude'] ?? null;
        $lon = $fields['geo.longitude'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lon) || abs($lat) > 90 || abs($lon) > 180 || ($fields['geo.private'] ?? '') === 'true') {
            return null;
        }

        return [deg2rad((float) $lat), deg2rad((float) $lon)];
    }

    private static function distance(array $a, array $b): float
    {
        $h = sin(($a[0] - $b[0]) / 2) ** 2 + cos($a[0]) * cos($b[0]) * sin(($a[1] - $b[1]) / 2) ** 2;

        return 12742 * asin(sqrt(min(1, $h)));
    }

    // Callers scope project access before reading. The scheduler has no user context.
    public static function report(int $project, string $ip = '', string $user = '', int $hours = 24): array
    {
        $scores = Reputation::scores();
        $paths = $targets = [];
        $watch = DB::table('security_watch')->where('project_id', $project)->get(['kind', 'indicator'])
            ->mapWithKeys(fn ($item) => [$item->kind.':'.$item->indicator => true])->all();
        $end = now()->toImmutable();
        $events = Operations::events($project)->where('s.deleting', false)
            ->whereBetween('e.received', [$end->subHours($hours), $end])
            ->where(fn ($q) => $q->whereNotNull('e.field_ip')->orWhereNotNull('e.field_user')->orWhereNotNull('s.geo_path'))
            ->when($ip !== '', fn ($q) => $q->where('e.field_ip', $ip))
            ->when($user !== '', fn ($q) => $q->where('e.field_user', $user))
            ->orderByDesc('e.received')->orderByDesc('e.id')->limit(2001)
            ->selectRaw('e.id,e.received,e.environment,e.field_ip,e.field_user,e.http_status,e.facets,s.name as stream,coalesce(i.summary,e.message) as summary')
            ->get();
        $timeline = $failures = $previous = $counts = $recent = [];
        foreach ($events->take(2000)->reverse() as $row) {
            $fields = json_decode($row->facets ?? '{}', true) ?: [];
            $time = strtotime($row->received.' UTC');
            $address = self::normalize('ip', $row->field_ip ?? '');
            $account = $row->field_user;
            $country = $fields['geo.country_code'] ?? '';
            $asn = $fields['geo.asn'] ?? '';
            $auth = $fields['tags.auth'] ?? $fields['context.auth'] ?? '';
            $message = mb_strtolower(trim($row->summary));
            if ($auth === '') {
                if ((int) $row->http_status === 401 || preg_match('/^(failed password|login failed|failed login|authentication failed|échec de connexion|invalid credentials)\b/u', $message)) {
                    $auth = 'failure';
                } elseif (in_array($message, ['login successful', 'login succeeded', 'connexion réussie'], true)) {
                    $auth = 'success';
                }
            }
            $signals = [];
            if ($address && in_array((int) $row->http_status, [403, 404], true)) {
                $path = $fields['context.path'] ?? $fields['tags.route'] ?? '';
                $path = is_string($path) ? trim(substr($path, 0, strcspn($path, '?#'))) : '';
                if ($path !== '') {
                    $origin = $row->environment."\0".$address;
                    $paths[$origin] = array_filter($paths[$origin] ?? [], fn ($t) => $t > $time - 60);
                    $distinct = ! isset($paths[$origin][$path]);
                    $paths[$origin][$path] = $time;
                    if ($distinct && count($paths[$origin]) >= 10) {
                        $signals['Possible HTTP scan'] = '×'.count($paths[$origin]).' / 60 s';
                    }
                }
            }
            if (isset($scores[$address])) {
                $signals['High-risk IP'] = $scores[$address].'/100';
            }
            $matches = [];
            foreach (['ip' => $address, 'country' => $country, 'asn' => $asn] as $kind => $value) {
                if ($value && isset($watch[$kind.':'.$value])) {
                    $matches[] = $kind.':'.$value;
                }
            }
            if ($matches) {
                $signals['Watchlist match'] = implode(' · ', $matches);
            }
            if ($account !== null && $account !== '') {
                $accountKey = $row->environment."\0user\0".$account;
                if ($auth === 'success') {
                    $attempts = array_filter($failures[$accountKey] ?? [], fn ($t) => $t > $time - 600);
                    if (count($attempts) >= 5) {
                        $signals['Success after failures'] = '×'.count($attempts).' / 10 min';
                    }
                    unset($failures[$accountKey]);
                } elseif ($auth === 'failure' && $address) {
                    $source = $row->environment."\0".$address;
                    $targets[$source][$account] = $time;
                    $targets[$source] = array_filter($targets[$source], fn ($t) => $t > $time - 600);
                    if (count($targets[$source]) >= 5) {
                        $signals['Multiple accounts targeted'] = '×'.count($targets[$source]).' / 10 min';
                    }
                }
            }
            if ($auth === 'failure') {
                foreach (['ip' => $address, 'user' => $account] as $kind => $identity) {
                    if ($identity === null || $identity === '') {
                        continue;
                    }
                    $key = $row->environment."\0".$kind."\0".$identity;
                    $failures[$key][] = $time;
                    while ($failures[$key][0] <= $time - 600) {
                        array_shift($failures[$key]);
                    }
                    if (count($failures[$key]) >= 5) {
                        $signals['Possible brute force'] = ($signals['Possible brute force'] ?? '').$kind.' ×'.count($failures[$key]).' / 10 min ';
                    }
                }
            }
            $related = null;
            if ($auth === 'success' && $account !== null && $account !== '' && $address && ($point = self::point($fields))) {
                $key = $row->environment."\0".$account;
                $last = $previous[$key] ?? null;
                if ($last && $last['address'] !== $address && $time > $last['time']) {
                    $km = self::distance($point, $last['point']);
                    $seconds = $time - $last['time'];
                    if ($km >= 500 && $km * 3600 / $seconds > 900) {
                        $related = $last['id'];
                        $signals['Impossible travel'] = $last['country'].' → '.$country.' · '.round($km).' km / '.ceil($seconds / 60).' min';
                    }
                }
                $previous[$key] = ['point' => $point, 'address' => $address, 'country' => $country, 'time' => $time, 'id' => $row->id];
            }
            foreach ($signals as $kind => $reason) {
                $counts[$kind] = ($counts[$kind] ?? 0) + 1;
                if ($time > $end->timestamp - 600) {
                    $recent[$kind] = ($recent[$kind] ?? 0) + 1;
                }
            }
            $timeline[] = ['id' => $row->id, 'utc' => $row->received, 'stream' => $row->stream, 'environment' => $row->environment,
                'ip' => $address, 'user' => $account, 'country' => $country, 'asn' => $asn, 'signals' => $signals, 'related' => $related,
                'message' => mb_substr($row->summary, 0, 160)];
        }

        return ['limited' => $events->count() > 2000, 'rows' => array_reverse($timeline), 'counts' => $counts, 'recent' => $recent];
    }

    public static function notify(int $project): void
    {
        foreach (self::report($project)['recent'] as $kind => $count) {
            if (! DB::table('notices')->where('project_id', $project)->where('kind', $kind)->where('created_at', '>', now()->subHour())->exists()) {
                Notices::publish($project,$kind,monitor: $count.' / 10 min');
            }
        }
    }
}
