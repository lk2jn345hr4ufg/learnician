<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\Post;
use App\Support\HtmlSanitizer;
use Carbon\Carbon;
use DOMElement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Copies blog posts from the old learnician.com into the new database, keeping their URLs:
 *   /{country}/{locale}/blog/{slug}  →  same URL on the new site.
 * Run it BEFORE the domain is switched to the new site (it reads the live old site).
 * Images are downloaded into public/uploads/blog/… so they survive the old site going away.
 */
class ImportOldBlog extends Command
{
    protected $signature = 'blog:import-old
        {--base=https://learnician.com : Old site address}
        {--market= : Only one market (cyprus, kz)}
        {--locale= : Only one language (en, uk, ru)}
        {--only= : Only this slug (for testing)}
        {--limit=0 : Stop after N posts per blog}
        {--exclude= : Skip posts whose slug or title matches this regular expression}
        {--update : Overwrite posts that were already imported}
        {--no-images : Keep image links pointing to the old site}
        {--keep-scripts : Keep scripts/forms in every post (by default only in posts that contain a calculator)}
        {--dry-run : Only list what would be imported}';

    protected $description = 'Import blog posts from the old learnician.com (same URLs, images downloaded)';

    private string $base;
    private array $stats = ['new' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'images' => 0];

    public function handle(): int
    {
        $this->base = rtrim($this->option('base'), '/');
        $markets = Country::where('is_active', true)->when($this->option('market'), fn ($q, $m) => $q->where('code', $m))->get();

        foreach ($markets as $market) {
            foreach ($market->locales as $locale) {
                if ($this->option('locale') && $this->option('locale') !== $locale) {
                    continue;
                }
                $this->importBlog($market, $locale);
            }
        }

        $this->newLine();
        $this->table(array_keys($this->stats), [array_values($this->stats)]);

        return self::SUCCESS;
    }

    private function importBlog(Country $market, string $locale): void
    {
        $indexUrl = "{$this->base}/{$market->code}/{$locale}/blog";
        $this->info("Blog index: {$indexUrl}");
        $html = $this->fetch($indexUrl);
        if ($html === null) {
            $this->warn('  could not load the index');

            return;
        }

        $posts = $this->postLinks($html, $indexUrl, "/{$market->code}/{$locale}/blog/");
        $this->line('  ' . count($posts) . ' posts found');
        $n = 0;
        foreach ($posts as $slug => $info) {
            if ($this->option('only') && $this->option('only') !== $slug) {
                continue;
            }
            if ($this->option('exclude') && (@preg_match($this->option('exclude'), $slug) || @preg_match($this->option('exclude'), $info['title']))) {
                $this->line("  - skip (excluded) {$slug}");
                $this->stats['skipped']++;
                continue;
            }
            if ((int) $this->option('limit') && $n >= (int) $this->option('limit')) {
                break;
            }
            $n++;
            $exists = Post::where('locale', $locale)->where('slug', $slug)->first();
            if ($exists && ! $this->option('update')) {
                $this->stats['skipped']++;
                continue;
            }
            if ($this->option('dry-run')) {
                $this->line("  • {$slug} — {$info['title']}" . ($info['date'] ? " ({$info['date']->toDateString()})" : ''));
                continue;
            }
            try {
                $this->importPost($market, $locale, $slug, $info, $exists);
            } catch (\Throwable $e) {
                $this->stats['failed']++;
                $this->error("  ✗ {$slug}: {$e->getMessage()}");
            }
            usleep(300_000);   // be gentle with the old server
        }
    }

    /** @return array<string, array{url:string, title:string, date:?Carbon}> keyed by decoded slug */
    private function postLinks(string $html, string $pageUrl, string $prefix): array
    {
        $c = new Crawler($html, $pageUrl);
        $out = [];
        foreach ($c->filter('a[href]') as $a) {
            $href = $a->getAttribute('href');
            $path = parse_url($href, PHP_URL_PATH) ?? '';
            if (! str_starts_with($path, $prefix) || strlen($path) <= strlen($prefix)) {
                continue;
            }
            $slug = rawurldecode(trim(substr($path, strlen($prefix)), '/'));
            if ($slug === '' || str_contains($slug, '/')) {
                continue;
            }
            $title = trim(preg_replace('/\s+/u', ' ', $a->textContent));
            $date = $this->dateNear($a);
            if (! isset($out[$slug]) || (mb_strlen($title) > mb_strlen($out[$slug]['title']))) {
                $out[$slug] = ['url' => $this->base . $path, 'title' => $title, 'date' => $date ?? ($out[$slug]['date'] ?? null)];
            }
        }

        return $out;
    }

    /** Date printed in the post card ("Jul 1, 2026" / "01.07.2026"), looking a few levels up from the link. */
    private function dateNear(DOMElement $a): ?Carbon
    {
        $node = $a;
        for ($i = 0; $i < 4 && $node; $i++) {
            if ($d = self::parseDate($node->textContent)) {
                return $d;
            }
            $node = $node->parentNode instanceof DOMElement ? $node->parentNode : null;
        }

        return null;
    }

    public static function parseDate(string $text): ?Carbon
    {
        $text = preg_replace('/\s+/u', ' ', $text);
        try {
            if (preg_match('/\b(\d{1,2})[\/.](\d{1,2})[\/.](20\d\d)\b/', $text, $m)) {          // 15/07/2026 (day first)
                [$d, $mo] = (int) $m[1] > 12 || (int) $m[2] <= 12 ? [(int) $m[1], (int) $m[2]] : [(int) $m[2], (int) $m[1]];

                return Carbon::create((int) $m[3], $mo, $d, 12);
            }
            if (preg_match('/\b(20\d\d)-(\d\d)-(\d\d)\b/', $text, $m)) {
                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], 12);
            }
            if (preg_match('/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.? (\d{1,2}), (20\d\d)\b/i', $text, $m)) {
                return Carbon::parse("{$m[1]} {$m[2]} {$m[3]} 12:00");
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private function importPost(Country $market, string $locale, string $slug, array $info, ?Post $existing): void
    {
        $html = $this->fetch($info['url']);
        if ($html === null) {
            throw new \RuntimeException('page not reachable');
        }
        $c = new Crawler($html, $info['url']);
        $meta = fn (string $n) => ($x = $c->filter("meta[property=\"{$n}\"], meta[name=\"{$n}\"]"))->count() ? trim((string) $x->first()->attr('content')) : '';

        $title = $c->filter('h1')->count() ? trim($c->filter('h1')->first()->text('')) : ($info['title'] ?: $slug);
        [$body, $date] = $this->articleBody($c);
        $date = $date ?? self::parseDate($meta('article:published_time')) ?? $info['date'] ?? now();

        $hasWidget = (bool) preg_match('/<(input|select|textarea|button)\b/i', $body);
        $keepScripts = $this->option('keep-scripts') || $hasWidget;
        $postDir = 'uploads/blog/' . Str::slug($locale . '-' . Str::limit($slug, 80, '')) ?: 'post';
        $rewrite = function (string $url, string $tag, string $attr) use ($postDir) {
            return $this->rewriteUrl($url, $tag, $attr, $postDir);
        };
        $clean = HtmlSanitizer::clean($body, $keepScripts, $rewrite);

        $cover = $meta('og:image');
        if (! $cover && preg_match('/<img[^>]+src="([^"]+)"/i', $clean, $m)) {
            $cover = $m[1];
        } elseif ($cover) {
            $cover = $this->rewriteUrl($cover, 'img', 'src', $postDir);
        }
        $description = $meta('description') ?: $meta('og:description');
        $excerpt = $description ?: Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('#<(script|style|table)\b.*?</\1>#is', '', $clean)))), 220);

        $post = $existing ?? new Post(['locale' => $locale, 'slug' => $slug]);
        $post->fill([
            'country_id' => $market->id,
            'title' => Str::limit($title, 250, ''),
            'excerpt' => $excerpt,
            'body' => $clean,
            'cover' => $cover ?: null,
            'meta_description' => $description ? Str::limit($description, 250, '') : null,
            'published_at' => $date,
        ])->save();

        $this->stats[$existing ? 'updated' : 'new']++;
        $this->line(sprintf('  ✓ %s%s', $slug, $hasWidget ? ' (calculator: scripts kept)' : ''));
    }

    /**
     * Finds the article: the smallest block around the H1 with real text, minus site chrome.
     * Also returns the "Published On: 15/07/2026" date and removes that line from the body.
     *
     * @return array{0:string, 1:?Carbon}
     */
    private function articleBody(Crawler $c): array
    {
        foreach (['.trix-content', 'article .content', '.post-content', '.blog-content', '.article-content', '.entry-content', 'article'] as $sel) {
            $n = $c->filter($sel);
            if ($n->count() && mb_strlen(trim($n->first()->text(''))) > 300) {
                $node = $n->first()->getNode(0);
                break;
            }
        }
        if (! isset($node)) {
            $h1 = $c->filter('h1')->count() ? $c->filter('h1')->first()->getNode(0) : null;
            $node = $h1?->parentNode;
            while ($node instanceof DOMElement && mb_strlen(trim($node->textContent)) - mb_strlen(trim($h1->textContent)) < 300 && $node->parentNode instanceof DOMElement && $node->tagName !== 'body') {
                $node = $node->parentNode;
            }
            $node ??= $c->filter('body')->getNode(0);
        }

        $date = null;
        $doc = $node->ownerDocument;
        $xp = new \DOMXPath($doc);
        // remove chrome inside the chosen block
        foreach ($xp->query('.//header | .//footer | .//nav | .//h1 | .//*[contains(@class,"breadcrumb")] | .//*[@aria-label="breadcrumb"]', $node) as $junk) {
            $junk->parentNode?->removeChild($junk);
        }
        foreach ($xp->query('.//*[contains(normalize-space(text()), "Published On") or contains(normalize-space(text()), "Опубликовано") or contains(normalize-space(text()), "Опубліковано")]', $node) as $el) {
            $holder = $el->parentNode instanceof DOMElement && mb_strlen(trim($el->parentNode->textContent)) < 60 ? $el->parentNode : $el;
            $date ??= self::parseDate($holder->textContent);
            $holder->parentNode?->removeChild($holder);
        }
        // breadcrumbs written as plain text "Home page / Cyprus / English"
        foreach ($xp->query('.//*[starts-with(normalize-space(.), "Home page /") or starts-with(normalize-space(.), "Главная /") or starts-with(normalize-space(.), "Головна /")]', $node) as $el) {
            if (mb_strlen(trim($el->textContent)) < 80) {
                $el->parentNode?->removeChild($el);
            }
        }

        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }

        return [$html, $date];
    }

    /** Old-site links → relative; images → downloaded copy under public/uploads/blog. */
    private function rewriteUrl(string $url, string $tag, string $attr, string $postDir): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:') || str_starts_with($url, 'data:')) {
            return $url;
        }
        $abs = str_starts_with($url, '//') ? 'https:' . $url : (preg_match('#^https?://#i', $url) ? $url : $this->base . '/' . ltrim($url, '/'));
        $host = parse_url($this->base, PHP_URL_HOST);
        $isOld = in_array(parse_url($abs, PHP_URL_HOST), [$host, 'www.' . $host], true);

        if (in_array($tag, ['img', 'source'], true) && $attr === 'src' && ! $this->option('no-images')) {
            return $this->downloadImage($abs, $postDir) ?? $abs;
        }
        if ($tag === 'a' && $isOld) {
            $p = parse_url($abs);

            return ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
        }

        return $abs;
    }

    private function downloadImage(string $url, string $postDir): ?string
    {
        $name = Str::limit(Str::slug(pathinfo(parse_url($url, PHP_URL_PATH) ?? 'image', PATHINFO_FILENAME)), 80, '') ?: 'image';
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
        $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'svg'], true) ? $ext : 'jpg';
        $file = "{$postDir}/{$name}-" . substr(sha1($url), 0, 6) . ".{$ext}";
        $path = public_path($file);
        if (! is_file($path)) {
            try {
                $res = Http::timeout(30)->withHeaders(['User-Agent' => config('scraper.user_agent')])->get($url);
            } catch (\Throwable) {
                return null;
            }
            if (! $res->successful() || ! str_starts_with((string) $res->header('Content-Type'), 'image/')) {
                return null;
            }
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $res->body());
            $this->stats['images']++;
        }

        return '/' . $file;
    }

    private function fetch(string $url): ?string
    {
        try {
            $res = Http::timeout(30)->retry(2, 1000, throw: false)
                ->withHeaders(['User-Agent' => config('scraper.user_agent'), 'Accept-Language' => 'en,ru,uk'])->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $res->successful() ? $res->body() : null;
    }
}
