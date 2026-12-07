<?php

namespace App\Scraping;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Finds the item URLs (property or project pages) on a developer site.
 *
 * Config (scrape_sources.discovery), one of:
 *   {"type":"sitemap", "url":"https://site/sitemap.xml", "include":"#/property/#", "exclude":"#/blog/#"}
 *   {"type":"listing", "start_urls":["https://site/projects"], "link_selector":"a.card",
 *        "include":"#/project/#", "next_selector":"a.next", "max_pages":20}
 *   {"type":"urls", "urls":["https://site/a", "https://site/b"]}
 */
class Discovery
{
    public function __construct(private Fetcher $fetcher) {}

    /** @return array{urls:list<string>, log:list<string>} */
    public function discover(array $config, string $baseUrl): array
    {
        $log = [];
        $limit = (int) ($config['limit'] ?? config('scraper.max_pages_per_run'));
        $urls = match ($config['type'] ?? 'sitemap') {
            'sitemap' => $this->fromSitemap($config['url'] ?? rtrim($baseUrl, '/') . '/sitemap.xml', $log),
            'listing' => $this->fromListing($config, $baseUrl, $log),
            'urls' => array_values($config['urls'] ?? []),
            default => throw new ScrapeException('Unknown discovery type: ' . ($config['type'] ?? '')),
        };

        $urls = array_values(array_unique(array_map(fn ($u) => Url::clean($u), $urls)));
        $urls = array_values(array_filter($urls, fn ($u) => $this->matches($u, $config)));
        $log[] = count($urls) . ' item URLs matched filters';

        // "rewrite": {"#/project/#": "/en/project/"} — e.g. the sitemap lists the Russian pages, we scrape the English ones.
        if (! empty($config['rewrite'])) {
            foreach ((array) $config['rewrite'] as $from => $to) {
                $urls = array_map(fn ($u) => preg_replace(self::regex($from), $to, $u) ?? $u, $urls);
            }
            $urls = array_values(array_unique($urls));
        }

        if (count($urls) > $limit) {
            $log[] = "Limited to first {$limit}";
            $urls = array_slice($urls, 0, $limit);
        }

        return ['urls' => $urls, 'log' => $log];
    }

    public function matches(string $url, array $config): bool
    {
        if (! empty($config['include']) && ! @preg_match(self::regex($config['include']), $url)) {
            return false;
        }
        if (! empty($config['exclude']) && @preg_match(self::regex($config['exclude']), $url)) {
            return false;
        }

        return true;
    }

    /** Accept "#.../#i" style or a bare pattern. */
    public static function regex(string $pattern): string
    {
        return @preg_match($pattern, '') === false ? '#' . str_replace('#', '\#', $pattern) . '#iu' : $pattern;
    }

    /** @return list<string> */
    private function fromSitemap(string $url, array &$log, int $depth = 0): array
    {
        if ($depth > 3) {
            return [];
        }
        $res = $this->fetcher->get($url);
        $xml = @simplexml_load_string($res['body'], 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        if (! $xml) {
            $log[] = "Not a valid sitemap: {$url}";

            return [];
        }
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $out = [];
        $children = $xml->xpath('//s:sitemap/s:loc') ?: $xml->xpath('//sitemap/loc') ?: [];
        foreach ($children as $loc) {
            $out = array_merge($out, $this->fromSitemap(trim((string) $loc), $log, $depth + 1));
        }
        $locs = $xml->xpath('//s:url/s:loc') ?: $xml->xpath('//url/loc') ?: [];
        foreach ($locs as $loc) {
            $out[] = trim((string) $loc);
        }
        $log[] = "Sitemap {$url}: " . count($locs) . ' URLs, ' . count($children) . ' child sitemaps';

        return $out;
    }

    /** @return list<string> */
    private function fromListing(array $config, string $baseUrl, array &$log): array
    {
        $queue = (array) ($config['start_urls'] ?? $config['url'] ?? [$baseUrl]);      // "url" accepted as a single start page
        $maxPages = (int) ($config['max_pages'] ?? 20);
        $seen = [];
        $out = [];
        while ($queue && count($seen) < $maxPages) {
            $page = array_shift($queue);
            if (isset($seen[$page])) {
                continue;
            }
            $seen[$page] = true;
            $res = $this->fetcher->get($page);
            $crawler = new Crawler($res['body'], $res['url']);
            $selector = $config['link_selector'] ?? 'a';
            $links = Selector::filter($crawler, $selector)->each(fn (Crawler $a) => $a->nodeName() === 'a' ? $a->link()->getUri() : ($a->filter('a')->count() ? $a->filter('a')->link()->getUri() : null));
            $links = array_filter($links);
            $out = array_merge($out, $links);
            $log[] = "Listing {$page}: " . count($links) . ' links';

            if (! empty($config['next_selector'])) {
                foreach (Selector::filter($crawler, $config['next_selector'])->filter('a, [href]')->each(fn (Crawler $a) => $a->attr('href')) as $href) {
                    if ($href && ! str_starts_with($href, '#') && ! str_starts_with($href, 'javascript')) {
                        $next = Url::absolute($href, $res['url']);
                        if (! isset($seen[$next])) {
                            $queue[] = $next;
                        }
                    }
                }
            }
        }

        return $out;
    }
}
