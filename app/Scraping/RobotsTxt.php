<?php

namespace App\Scraping;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Minimal robots.txt support: honours Disallow/Allow for "*" and our bot name. */
class RobotsTxt
{
    public function allows(string $url): bool
    {
        $parts = parse_url($url);
        if (empty($parts['host'])) {
            return true;
        }
        $origin = ($parts['scheme'] ?? 'https') . '://' . $parts['host'];
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $rules = Cache::remember('robots:' . $origin, 86400, fn () => $this->fetchRules($origin));

        $best = null;
        foreach ($rules as [$type, $prefix]) {
            if ($prefix === '') {
                continue;
            }
            $regex = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($prefix, '#')) . '#';
            if (preg_match($regex, $path) && (! $best || strlen($prefix) > strlen($best[1]))) {
                $best = [$type, $prefix];
            }
        }

        return ! $best || $best[0] === 'allow';
    }

    /** @return list<array{0:string,1:string}> */
    private function fetchRules(string $origin): array
    {
        try {
            $res = Http::withHeaders(['User-Agent' => config('scraper.user_agent')])->timeout(10)->get($origin . '/robots.txt');
        } catch (\Throwable) {
            return [];
        }
        if (! $res->successful()) {
            return [];
        }

        return self::parse($res->body());
    }

    /** @return list<array{0:string,1:string}> */
    public static function parse(string $txt): array
    {
        $rules = [];
        $applies = false;
        $inAgents = false;
        foreach (preg_split('/\R/', $txt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if (! $inAgents) {
                    $applies = false;
                }
                $inAgents = true;
                $applies = $applies || $v === '*' || stripos($v, 'learnician') !== false || stripos($v, 'spiti') !== false;
                continue;
            }
            $inAgents = false;
            if ($applies && in_array($k, ['allow', 'disallow'], true)) {
                $rules[] = [$k, $v];
            }
        }

        return $rules;
    }
}
