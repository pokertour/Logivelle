<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class DiskTrend
{
    public static function path(): string
    {
        return DB::getDriverName() === 'sqlite' ? dirname(DB::connection()->getDatabaseName()) : storage_path();
    }

    private static function key(): string
    {
        return 'disk.history.'.sha1(gethostname().self::path());
    }

    public static function record(): void
    {
        $free = @disk_free_space(self::path());
        if ($free === false) {
            return;
        }
        $now = now()->timestamp;
        $points = cache(self::key(), []);
        $points[$now] = $free;
        cache()->put(self::key(), array_filter($points, fn ($t) => $t >= $now - 604800, ARRAY_FILTER_USE_KEY), 691200);
    }

    public static function estimate(array $points, float $free, int $now): ?float
    {
        $points = array_filter($points, fn ($t) => $t >= $now - 604800 && $t <= $now - 86400, ARRAY_FILTER_USE_KEY);
        if (! $points) {
            return null;
        }
        $then = min(array_keys($points));
        $used = $points[$then] - $free;

        return $used > 0 ? round($free * ($now - $then) / 86400 / $used, 1) : null;
    }

    public static function days(float $free): ?float
    {
        return self::estimate(cache(self::key(), []), $free, now()->timestamp);
    }
}
