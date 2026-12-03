<?php

namespace App\Scraping;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class Fetcher
{
    /** @var array<string,float> host => microtime of last request (per process) */
    private static array $lastHit = [];

    public function __construct(private RobotsTxt $robots) {}

    /**
     * @return array{status:int, body:string, url:string}
     * @throws ScrapeException
     */
    public function get(string $url): array
    {
        if (config('scraper.respect_robots') && ! $this->robots->allows($url)) {
            throw new ScrapeException("Blocked by robots.txt: {$url}", 0);
        }
        $this->throttle($url);

        try {
            $response = Http::withHeaders([
                'User-Agent' => config('scraper.user_agent'),
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en,ru;q=0.8,uk;q=0.7',
            ])
                ->timeout(config('scraper.timeout'))
                ->retry(2, 2000, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->get($url);
        } catch (\Throwable $e) {
            throw new ScrapeException("Request failed: {$e->getMessage()}", 0, $e);
        }

        if (! $response->successful()) {
            throw new ScrapeException("HTTP {$response->status()} for {$url}", $response->status());
        }

        $body = $response->body();
        if (str_ends_with(parse_url($url, PHP_URL_PATH) ?? '', '.gz') || str_starts_with($body, "\x1f\x8b")) {
            $body = @gzdecode($body) ?: $body;
        }

        return ['status' => $response->status(), 'body' => $body, 'url' => (string) ($response->effectiveUri() ?? $url)];
    }

    private function throttle(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        $delay = config('scraper.delay_ms') / 1000;
        // Cache-based so separate queue workers also space out requests.
        $key = 'scraper:last:' . $host;
        $last = max(self::$lastHit[$host] ?? 0, (float) Cache::get($key, 0));
        $wait = $last + $delay - microtime(true);
        if ($wait > 0 && $delay > 0) {
            usleep((int) (min($wait, 10) * 1_000_000));
        }
        self::$lastHit[$host] = microtime(true);
        Cache::put($key, self::$lastHit[$host], 60);
    }
}
