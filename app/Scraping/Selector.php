<?php

namespace App\Scraping;

use Symfony\Component\DomCrawler\Crawler;

/** CSS selector by default, XPath when prefixed with "xpath:" */
class Selector
{
    public static function filter(Crawler $crawler, string $selector): Crawler
    {
        $selector = trim($selector);
        try {
            return str_starts_with($selector, 'xpath:')
                ? $crawler->filterXPath(substr($selector, 6))
                : $crawler->filter($selector);
        } catch (\Throwable $e) {
            throw new ScrapeException("Bad selector \"{$selector}\": {$e->getMessage()}");
        }
    }
}
