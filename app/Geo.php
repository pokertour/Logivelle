<?php

namespace App;

use Illuminate\Support\Facades\Http;
use MaxMind\Db\Reader;

final class Geo
{
    private array $readers = [];

    private array $cache = [];

    public static function distribution($query, string $mode = 'countries')
    {
        $columns = ['code' => Explorer::column('geo.country_code')];
        if ($mode === 'security') {
            $query->whereIn('e.level', array_slice(Operations::LEVELS, 3));
        }
        if (in_array($mode, ['heat', 'points'])) {
            $columns['lat'] = Explorer::column('geo.latitude');
            $columns['lng'] = Explorer::column('geo.longitude');
        }
        foreach ($columns as $alias => $column) {
            $query->whereRaw("$column is not null")->selectRaw("$column as $alias")->groupByRaw($column);
        }

        return $query->selectRaw('count(*) as hits')->orderByDesc('hits')->orderBy('code')->limit(500)->get();
    }

    public static function path(string $type): string
    {
        return config('instance.geo')."/GeoLite2-$type.mmdb";
    }

    private static function reader(string $type): Reader
    {
        $path = self::path($type);
        clearstatcache(true, $path);
        $reader = new Reader($path);
        if ($reader->metadata()->databaseType !== 'GeoLite2-'.$type) {
            $reader->close();
            throw new \RuntimeException('Unexpected GeoLite2 edition');
        }

        return $reader;
    }

    public static function status(string $type): array
    {
        $path = self::path($type);
        clearstatcache(true);
        try {
            $reader = self::reader($type);
            $date = gmdate('Y-m-d', (int) $reader->metadata()->buildEpoch);
            $reader->close();

            return ['state' => 'Ready', 'edition' => $date];
        } catch (\Throwable) {
            // Permission probes can disagree with the actual reader on mounted filesystems.
            $root = dirname($path);
            if ((is_dir($root) && ! is_executable($root)) || (is_file($path) && ! is_readable($path))) {
                return ['state' => 'Access denied'];
            }

            return ['state' => is_file($path) ? 'Invalid or unreadable database' : 'File not found'];
        }
    }

    public static function open(?string $field): ?self
    {
        if (! $field || ! (Instance::get('geo')['enabled'] ?? false)) {
            return null;
        }
        $geo = new self;
        foreach (['City', 'ASN'] as $type) {
            $file = self::path($type);
            clearstatcache(true, $file);
            if (is_file($file)) {
                try {
                    $geo->readers[$type] = self::reader($type);
                } catch (\Throwable) {
                    logger()->warning("GeoIP $type unavailable");
                }
            }
        }

        return $geo;
    }

    public function lookup(mixed $ip): array
    {
        if (! is_string($ip) || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return [];
        }
        if (isset($this->cache[$ip])) {
            return $this->cache[$ip];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return ['private' => true];
        }
        $records = [];
        foreach ($this->readers as $type => $reader) {
            try {
                $records[$type] = $reader->get($ip);
            } catch (\Throwable) {
                unset($this->readers[$type]);
                logger()->warning("GeoIP $type lookup failed");
            }
        }
        $c = $records['City'] ?? [];
        $a = $records['ASN'] ?? [];

        return $this->cache[$ip] = array_filter([
            'private' => false, 'country_code' => $c['country']['iso_code'] ?? null,
            'country' => $c['country']['names']['en'] ?? null,
            'city' => $c['city']['names']['en'] ?? null, 'region' => $c['subdivisions'][0]['names']['en'] ?? null,
            'latitude' => $c['location']['latitude'] ?? null, 'longitude' => $c['location']['longitude'] ?? null,
            'asn' => isset($a['autonomous_system_number']) ? 'AS'.$a['autonomous_system_number'] : null,
            'organization' => $a['autonomous_system_organization'] ?? null,
        ], fn ($v) => $v !== null);
    }

    public static function install(string $source, ?string $expected = null): void
    {
        $root = config('instance.geo');
        if (! is_dir($root)) {
            mkdir($root, 0700, true);
        }
        $tmp = tempnam($root, 'db');
        try {
            if ($root === '/data/geo' && is_file(base_path('.logivelle-container')) && fileowner($tmp) === 0) {
                throw new \RuntimeException('Run GeoIP commands with docker compose exec -u www-data app php artisan.');
            }
            if (! copy($source, $tmp)) {
                throw new \RuntimeException;
            }
            $reader = new Reader($tmp);
            $type = match ($reader->metadata()->databaseType) {
                'GeoLite2-City' => 'City','GeoLite2-ASN' => 'ASN',
            };
            $reader->close();
            if ($expected !== null && $expected !== $type) {
                throw new \RuntimeException;
            }
            chmod($tmp, 0600);
            if (! rename($tmp, self::path($type))) {
                throw new \RuntimeException;
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public static function refresh(): void
    {
        $settings = Instance::get('geo');
        if (empty($settings['enabled']) || empty($settings['auto'])) {
            return;
        }
        foreach (['City', 'ASN'] as $type) {
            $archive = tempnam(sys_get_temp_dir(), 'geo');
            $db = tempnam(sys_get_temp_dir(), 'mmdb');
            try {
                $name = "GeoLite2-$type";
                Http::withBasicAuth($settings['account'], $settings['license'])
                    ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                    ->timeout(120)->sink($archive)->get("https://download.maxmind.com/geoip/databases/$name/download?suffix=tar.gz")->throw();
                // Extract just the expected regular file, never archive paths or links.
                self::extract($archive, $db, $name);
                self::install($db, $type);
                self::reader($type)->close();
                Instance::put('geo_'.$type, ['status' => 'OK', 'root' => config('instance.geo'), 'time' => now()->toDateTimeString()]);
            } catch (\Throwable) {
                Instance::put('geo_'.$type, ['status' => 'Failed', 'time' => now()->toDateTimeString()]);
                logger()->warning("GeoIP $type update failed");
            } finally {
                unlink($archive);
                unlink($db);
            }
        }
    }

    public static function extract(string $archive, string $db, string $name): void
    {
        $gz = gzopen($archive, 'rb');
        try {
            for ($i = 0; $i < 32; $i++) {
                $header = gzread($gz, 512);
                if (strlen($header) !== 512) {
                    break;
                }
                $size = octdec(trim(substr($header, 124, 12)));
                if ($size > 268435456) {
                    break;
                }
                $take = basename(rtrim(substr($header, 0, 100), "\0")) === "$name.mmdb" && $header[156] === '0';
                $out = $take ? fopen($db, 'wb') : null;
                try {
                    for ($left = $size; $left > 0; $left -= 65536) {
                        $chunk = gzread($gz, min(65536, 512 * (int) ceil($left / 512)));
                        if (strlen($chunk) < min(65536, $left)) {
                            throw new \RuntimeException;
                        }
                        if ($take && (! $out || fwrite($out, substr($chunk, 0, $left)) !== min(65536, $left))) {
                            throw new \RuntimeException;
                        }
                    }
                } finally {
                    if ($out) {
                        fclose($out);
                    }
                }
                if ($take) {
                    return;
                }
            }
        } finally {
            gzclose($gz);
        }

        throw new \RuntimeException;
    }
}
