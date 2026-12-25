<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Explorer
{
    private static ?\WeakMap $functions = null;

    private const FIELDS = [
        'id' => 'e.id', 'level' => 'e.level', 'env' => 'e.environment', 'environment' => 'e.environment',
        'request_id' => 'e.request_id', 'release' => 'e.release_name', 'stream' => 's.name',
        'status' => 'e.http_status', 'http_status' => 'e.http_status', 'state' => 'i.status',
        'ip' => 'e.field_ip', 'user' => 'e.field_user', 'category' => 'e.field_category',
        'parse_state' => 'e.parse_state', 'bytes' => 'e.wire_bytes',
    ];

    public static function dynamic(string $field): bool
    {
        return strlen($field) <= 100 && preg_match('/^(context|tags|exception|geo)(\.[a-zA-Z0-9_-]+){1,6}$/D', $field)
            && ! str_starts_with($field, 'context._raw') && ! str_starts_with($field, 'exception.trace');
    }

    // Only index cleaned, short scalar values. Never duplicate raw lines or stack traces.
    public static function facets(array $event): string
    {
        $fields = [];
        foreach (Arr::dot(['geo'=>$event['geo'] ?? []] + Arr::only($event, ['tags', 'context', 'exception'])) as $key => $value) {
            if (! self::dynamic($key) || ! is_scalar($value) || strlen((string) $value) > 255) {
                continue;
            }
            $fields[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            if (count($fields) >= 32 + count($event['geo'] ?? [])) {
                break;
            }
        }

        return json_encode((object) $fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public static function column(string $field): string
    {
        if (isset(self::FIELDS[$field])) {
            return self::FIELDS[$field];
        }
        if ($field === 'message') {
            return 'coalesce(i.summary,e.message)';
        }
        if (! self::dynamic($field)) {
            throw new InvalidArgumentException;
        }

        // A single quoted JSON key, with the path restricted to the grammar above.
        return DB::connection()->getQueryGrammar()->wrap('e.facets->'.$field);
    }

    private static function groups(string $expression): array
    {
        if (mb_strlen($expression) > 500) {
            throw new InvalidArgumentException;
        }
        $groups = [[]];
        $pending = false;
        $negate = false;
        $offset = 0;
        $text = trim($expression);
        $n = 0;
        while ($offset < strlen($text)) {
            if (++$n > 48 || ! preg_match('/\G(?:[^\s"]++|"(?:[^"\\\\]++|\\\\.)*+")++\s*/u', $text, $match, 0, $offset)) {
                throw new InvalidArgumentException;
            }
            $offset += strlen($match[0]);
            $token = trim($match[0]);
            if (in_array($token, ['AND', 'OR'], true)) {
                if ($pending || ! $groups[array_key_last($groups)]) {
                    throw new InvalidArgumentException;
                }
                if ($token === 'OR') {
                    $groups[] = [];
                }
                $pending = true;

                continue;
            }
            if ($token === 'NOT') {
                $negate = ! $negate;
                $pending = true;

                continue;
            }
            if (str_starts_with($token, '-')) {
                $negate = ! $negate;
                $token = substr($token, 1);
            }
            $field = 'message';
            $op = '~';
            if (! preg_match('~^[a-zA-Z]+://~', $token) && preg_match('/^([\w.-]+)(:>=|:<=|:>|:<|>=|<=|!=|:|=|>|<|~)(.*)$/uD', $token, $parts)) {
                [, $field,$op,$token] = $parts;
                if ($op === '!=') {
                    $negate = ! $negate;
                }
                $op = match ($op) {
                    ':','!=' => '=',default => ltrim($op, ':')
                };
                self::column($field);
            }
            if ($token === '') {
                throw new InvalidArgumentException;
            }
            if (in_array($field, ['id', 'bytes', 'status', 'http_status']) && $op === '~') {
                throw new InvalidArgumentException;
            }
            $value = $token[0] === '"' ? json_decode($token, true) : $token;
            if (! is_string($value) || str_contains($value, "\0")) {
                throw new InvalidArgumentException;
            }
            if (in_array($op, ['>', '<', '>=', '<=']) && ! preg_match('/^-?[0-9]{1,20}([.][0-9]{1,8})?$/D', $value)) {
                throw new InvalidArgumentException;
            }
            if (in_array($field, ['id', 'status', 'http_status', 'bytes']) && (! ctype_digit($value) || strlen($value) > 18)) {
                throw new InvalidArgumentException;
            }
            $groups[array_key_last($groups)][] = [$field, $op, $value, $negate];
            $pending = $negate = false;
        }
        if ($pending) {
            throw new InvalidArgumentException;
        }

        return $groups;
    }

    public static function refine(string $expression, string $field, string $value, bool $exclude): string
    {
        self::column($field);
        $term = ($exclude ? '-' : '').$field.':'.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $terms = [];
        foreach (self::groups($expression) as $group) {
            $parts = [];
            foreach ($group as [$key,$op,$v,$not]) {
                $parts[] = ($not ? '-' : '').$key.$op.json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $parts[] = $term;
            $terms[] = implode(' ', $parts);
        }
        $result = implode(' OR ', $terms);
        if (! self::valid($result)) {
            throw new InvalidArgumentException;
        }

        return $result;
    }

    public static function valid(string $expression): bool
    {
        try {
            self::groups($expression);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public static function apply(Builder $query, string $expression): Builder
    {
        try {
            $groups = self::groups($expression);
        } catch (InvalidArgumentException) {
            return $query->whereRaw('1=0');
        }

        // Keep the entire disjunction inside the caller's application scope.
        return $query->where(function ($outer) use ($groups) {
            foreach ($groups as $terms) {
                $outer->orWhere(function ($branch) use ($terms) {
                    foreach ($terms as [$field,$op,$value,$not]) {
                        $col = self::column($field);
                        $branch->where(function ($part) use ($col, $field, $op, $value, $not) {
                            if ($not) {
                                $part->whereRaw("$col is null")->orWhereNot(fn ($q) => self::predicate($q, $col, $field, $op, $value));
                            } else {
                                self::predicate($part, $col, $field, $op, $value);
                            }
                        });
                    }
                });
            }
        });
    }

    public static function statusFilter(Builder $query, string $value): void
    {
        // SQLite can seek events_status_window only with its leading level key.
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $query->whereIn('e.level', Operations::LEVELS);
        }
        $query->where('e.http_status', $value);
    }

    private static function predicate($q, $col, $field, $op, $value): void
    {
        if ($op === '~') {
            $pattern = '%'.strtr(mb_strtolower($value), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $lower = 'lower';
            if (DB::getDriverName() === 'sqlite' && preg_match('/[^\\x00-\\x7F]/', $value)) {
                $pdo = DB::connection()->getPdo();
                self::$functions ??= new \WeakMap;
                if (! isset(self::$functions[$pdo])) {
                    $pdo->sqliteCreateFunction('lv_lower', static fn ($s) => is_null($s) ? null : mb_strtolower($s), 1);
                    self::$functions[$pdo] = true;
                }
                $lower = 'lv_lower';
            }
            $q->whereRaw("$lower($col) like ? escape '!'", [$pattern]);
        } elseif ($op === '=' && in_array($field, ['status', 'http_status'], true)) {
            self::statusFilter($q, $value);
        } elseif ($op === '=') {
            $q->whereRaw("$col = ?", [$value]);
        } elseif (in_array($field, ['status', 'http_status', 'bytes', 'id'])) {
            // Selective 5xx ranges can use the existing SQLite covering index.
            if (in_array($field, ['status', 'http_status'], true) && in_array($op, ['>', '>='], true)
                && (int) $value >= 499 && $q->getConnection()->getDriverName() === 'sqlite') {
                $q->whereIn('e.level', Operations::LEVELS);
            }
            $q->whereRaw("$col $op ?", [$value]);
        } else {
            $numeric = match (DB::getDriverName()) {
                'sqlite' => "json_type(case when json_valid($col) then $col else 'null' end) in ('integer','real')",
                'pgsql' => "$col ~ '^-?[0-9]+([.][0-9]+)?$'",
                default => "$col regexp '^-?[0-9]+([.][0-9]+)?$'",
            };
            $q->whereRaw("case when $numeric then cast($col as decimal(30,8)) end $op cast(? as decimal(30,8))",[$value]);
        }
    }
}
