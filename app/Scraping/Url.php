<?php

namespace App\Scraping;

class Url
{
    public static function absolute(string $href, string $base): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return $href;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($href, '//')) {
            return ($b['scheme'] ?? 'https') . ':' . $href;
        }
        if (str_starts_with($href, '/')) {
            return $origin . self::dotSegments($href);
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin . self::dotSegments($dir . $href);
    }

    /** Drop fragments, tracking params, trailing junk — so the same page always gets the same key. */
    public static function clean(string $url): string
    {
        $url = preg_replace('/#.*$/', '', trim($url));
        $parts = parse_url($url);
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $q);
            $q = array_filter($q, fn ($k) => ! preg_match('/^(utm_|fbclid|gclid|yclid|_ga)/i', $k), ARRAY_FILTER_USE_KEY);
            ksort($q);
            $url = strtok($url, '?') . ($q ? '?' . http_build_query($q) : '');
        }

        return $url;
    }

    /**
     * Thumbnail URL → original photo, for CMSes whose thumbnail naming is predictable:
     * Next.js /_next/image?url=…, Wix /v1/fill/…, WordPress -870x420.jpg, OpenCart /image/cache/…-640x480.png
     */
    public static function fullSize(string $url): string
    {
        $p = parse_url($url);
        if (str_contains($url, '/_next/image') && ! empty($p['query'])) {
            parse_str($p['query'], $q);
            if (! empty($q['url'])) {
                return self::absolute(preg_replace('/\?v=\d+$/', '', $q['url']), $url);
            }
        }
        if (str_contains($url, 'static.wixstatic.com/media/')) {
            return preg_replace('#(/media/[^/]+?\.(?:jpe?g|png|webp))/v1/.*$#i', '$1', $url);
        }
        if (str_contains($url, '/wp-content/uploads/')) {
            return preg_replace('/-\d{2,4}x\d{2,4}(\.(?:jpe?g|png|webp|avif))(\?.*)?$/i', '$1', $url);
        }
        if (preg_match('#/image/cache/catalog/#', $url)) {
            return preg_replace(['#/image/cache/catalog/#', '/-\d{2,4}x\d{2,4}(\.(?:jpe?g|png))$/i'], ['/image/catalog/', '$1'], $url);
        }

        return $url;
    }

    private static function dotSegments(string $path): string
    {
        [$p, $rest] = array_pad(explode('?', $path, 2), 2, null);
        $out = [];
        foreach (explode('/', $p) as $seg) {
            if ($seg === '..') {
                array_pop($out);
            } elseif ($seg !== '.') {
                $out[] = $seg;
            }
        }

        return implode('/', $out) . ($rest !== null ? '?' . $rest : '');
    }
}
