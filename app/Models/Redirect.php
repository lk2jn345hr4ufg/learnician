<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Redirect extends Model
{
    protected $guarded = [];
    protected $casts = ['preserve_query' => 'boolean', 'is_active' => 'boolean', 'last_hit_at' => 'datetime'];

    public const CACHE_KEY = 'redirects:rules';

    protected static function booted(): void
    {
        static::saving(function (self $r) {
            if ($r->match_type !== 'regex') {
                $r->from_path = self::normalize($r->from_path);
            }
            $r->from_hash = sha1($r->match_type === 'exact' ? mb_strtolower($r->from_path) : $r->from_path);
        });
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** "/Foo/bar/" , "foo/bar", "https://learnician.com/foo/bar?x" → "/Foo/bar" (query dropped, decoded) */
    public static function normalize(string $path): string
    {
        $path = trim($path);
        if (preg_match('#^https?://#i', $path)) {
            $path = parse_url($path, PHP_URL_PATH) ?? '/';
        }
        $path = rawurldecode(strtok($path, '?#') ?: '/');

        return '/' . trim($path, '/');
    }

    /**
     * Finds the target for a request path. Returns [Redirect, resolved target URL] or null.
     * Exact matches win (case-insensitive), then prefix rules (longest first), then regex rules.
     */
    public static function resolve(string $path): ?array
    {
        $path = self::normalize($path);
        $rules = Cache::rememberForever(self::CACHE_KEY, fn () => self::where('is_active', true)
            ->get(['id', 'from_path', 'from_hash', 'match_type', 'to_url', 'status', 'preserve_query'])
            ->map->getAttributes()->all());

        foreach ($rules as $r) {
            if ($r['match_type'] === 'exact' && $r['from_hash'] === sha1(mb_strtolower($path))) {
                return [$r, $r['to_url']];
            }
        }

        $prefix = array_filter($rules, fn ($r) => $r['match_type'] === 'prefix');
        usort($prefix, fn ($a, $b) => strlen($b['from_path']) <=> strlen($a['from_path']));
        foreach ($prefix as $r) {
            $base = rtrim(preg_replace('#/?\*$#', '', $r['from_path']), '/');
            if ($base === '' || strcasecmp($path, $base) === 0 || stripos($path, $base . '/') === 0) {
                $rest = ltrim(substr($path, strlen($base)), '/');

                return [$r, str_replace('$1', $rest, $r['to_url'])];
            }
        }

        foreach ($rules as $r) {
            if ($r['match_type'] === 'regex' && @preg_match($r['from_path'], $path, $m)) {
                $to = preg_replace_callback('/\$(\d+)/', fn ($x) => $m[(int) $x[1]] ?? '', $r['to_url']);

                return [$r, $to];
            }
        }

        return null;
    }

    public static function recordHit(int $id): void
    {
        DB::table('redirects')->where('id', $id)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);
    }
}
