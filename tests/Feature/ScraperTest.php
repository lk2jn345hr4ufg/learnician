<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Developer;
use App\Models\Property;
use App\Models\ScrapedItem;
use App\Models\ScrapeSource;
use App\Scraping\Applier;
use App\Scraping\Extractor;
use App\Scraping\Normalizer;
use App\Scraping\ScrapeRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScraperTest extends TestCase
{
    use RefreshDatabase;

    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['scraper.delay_ms' => 0]);
        Http::fake(function ($request) {
            $url = (string) $request->url();
            if (str_ends_with($url, '/robots.txt')) {
                return Http::response("User-agent: *\nDisallow: /private/\n");
            }

            return isset($this->pages[$url]) ? Http::response($this->pages[$url]) : Http::response('nope', 404);
        });
    }

    private function sitemap(array $urls): string
    {
        return '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            . implode('', array_map(fn ($u) => "<url><loc>{$u}</loc></url>", $urls)) . '</urlset>';
    }

    private function unitPage(string $title, string $price, int $beds, string $status = 'Available'): string
    {
        return <<<HTML
<html><head><title>{$title} | Dev</title>
<meta property="og:image" content="/img/{$beds}.jpg">
<meta name="description" content="Great {$title} near the sea">
</head><body>
<h1>{$title}</h1>
<div class="price">Price: € {$price}</div>
<ul class="specs">
  <li><span>Bedrooms</span> <b>{$beds}</b></li>
  <li><span>Covered area</span> <b>121 m²</b></li>
  <li><span>Location</span> <b>Limassol - City centre</b></li>
</ul>
<span class="badge">{$status}</span>
<div class="gallery"><img data-src="/img/a.jpg"><img src="/img/b.jpg"></div>
<p class="project">Homer Residences</p>
</body></html>
HTML;
    }

    private function source(): ScrapeSource
    {
        $dev = Developer::where('slug', '477-property-gallery')->first();

        return ScrapeSource::create([
            'developer_id' => $dev->id, 'country_id' => $dev->country_id, 'name' => 'Test',
            'base_url' => 'https://dev.test', 'entity' => 'property',
            'discovery' => ['type' => 'sitemap', 'url' => 'https://dev.test/sitemap.xml', 'include' => '#/unit/#'],
            'extraction' => [
                'price' => '.price',
                'images' => ['selector' => '.gallery img'],
                'sale_status' => ['selector' => '.badge', 'map' => ['sold' => 'sold', 'reserved' => 'reserved'], 'default' => 'available'],
                'city' => ['label' => 'Location'],
                'project' => '.project',
            ],
            'defaults' => ['locale' => 'en'],
            'missing_threshold' => 2,
        ]);
    }

    public function test_full_lifecycle_new_update_gone_returned(): void
    {
        $source = $this->source();
        $runner = app(ScrapeRunner::class);
        $this->pages = [
            'https://dev.test/sitemap.xml' => $this->sitemap(['https://dev.test/unit/301', 'https://dev.test/unit/302', 'https://dev.test/blog/x']),
            'https://dev.test/unit/301' => $this->unitPage('Homer Residences Apartment 301', '565,000', 3),
            'https://dev.test/unit/302' => $this->unitPage('Homer Residences Apartment 302', '420.000', 2),
        ];

        // 1. First run: two new pending items, nothing public yet
        $run = $runner->runSync($source);
        $this->assertSame('success', $run->status);
        $this->assertSame(2, $run->urls_found);
        $this->assertSame(2, $run->items_new);
        $this->assertSame(0, Property::count());

        $item = ScrapedItem::where('url', 'https://dev.test/unit/301')->first();
        $this->assertSame('pending', $item->state);
        $this->assertEquals(565000, $item->data['price']);
        $this->assertSame(3, $item->data['bedrooms']);
        $this->assertEquals(121, $item->data['area_covered']);
        $this->assertSame(['https://dev.test/img/a.jpg', 'https://dev.test/img/b.jpg'], $item->data['images']);

        // 2. Moderator approves → published property linked to auto-created project + Limassol
        $property = app(Applier::class)->approve($item);
        $this->assertSame('published', $property->status);
        $this->assertSame('Homer Residences Apartment 301', $property->tr('title', 'en'));
        $this->assertSame(City::where('slug->en', 'limassol')->value('id'), $property->city_id);
        $this->assertSame('Homer Residences', $property->project->tr('name'));
        $this->assertEquals(565000, $property->project->fresh()->price_from);
        $this->assertNotNull($property->property_type_id, 'type resolved from "Apartment" in title');

        // 3. Price drops and unit gets reserved → auto-applied
        $this->pages['https://dev.test/unit/301'] = $this->unitPage('Homer Residences Apartment 301', '549,000', 3, 'Reserved');
        $run = $runner->runSync($source);
        $this->assertSame(1, $run->items_updated);
        $property->refresh();
        $this->assertEquals(549000, $property->price);
        $this->assertSame('reserved', $property->sale_status);
        $this->assertEquals(['old' => 565000, 'new' => 549000], $item->fresh()->changes()->where('type', 'updated')->first()->diff['price']);

        // 4. Unit disappears: missing once (below threshold), then deleted with a 301 to the developer
        $this->pages['https://dev.test/sitemap.xml'] = $this->sitemap(['https://dev.test/unit/302', 'https://dev.test/unit/303']);
        $this->pages['https://dev.test/unit/303'] = $this->unitPage('Homer Residences Apartment 303', '600,000', 3);
        $runner->runSync($source);
        $this->assertNotNull($property->fresh());
        $run = $runner->runSync($source);
        $this->assertSame(1, $run->items_deactivated);
        $this->assertNull(Property::find($property->id));
        $this->assertTrue($item->fresh()->is_gone);
        $this->assertNull($item->fresh()->target_id);

        $this->withoutVite();
        $this->get("/cyprus/en/property/{$property->id}-{$property->slug}")->assertStatus(301)
            ->assertRedirect('/cyprus/en/properties/developers/477-property-gallery');
        $this->get("/cyprus/ru/property/{$property->id}-anything")->assertStatus(301)
            ->assertRedirect('/cyprus/ru/properties/developers/477-property-gallery');
        $this->get('/cyprus/en/property/99999-never-existed')->assertNotFound();

        // 5. It comes back → back to moderation (pending) to be published again
        $this->pages['https://dev.test/sitemap.xml'] = $this->sitemap(['https://dev.test/unit/301', 'https://dev.test/unit/302', 'https://dev.test/unit/303']);
        $runner->runSync($source);
        $this->assertFalse($item->fresh()->is_gone);
        $this->assertSame('pending', $item->fresh()->state);
    }

    public function test_safety_stop_when_site_is_broken(): void
    {
        $source = $this->source();
        $source->update(['missing_threshold' => 1]);
        $runner = app(ScrapeRunner::class);
        $urls = array_map(fn ($i) => "https://dev.test/unit/{$i}", range(1, 6));
        $this->pages['https://dev.test/sitemap.xml'] = $this->sitemap($urls);
        foreach ($urls as $i => $u) {
            $this->pages[$u] = $this->unitPage("Villa {$i}", '900,000', 4);
        }
        $runner->runSync($source);
        app(Applier::class)->approve(ScrapedItem::first());

        // Sitemap suddenly lists only 1 URL (site redesign / outage) → nothing is deactivated
        $this->pages['https://dev.test/sitemap.xml'] = $this->sitemap([$urls[0]]);
        $run = $runner->runSync($source);
        $this->assertSame('partial', $run->status);
        $this->assertSame(0, $run->items_deactivated);
        $this->assertSame(1, Property::count());
        $this->assertStringContainsString('Safety stop', $run->log);
    }

    public function test_listing_discovery_with_pagination_and_robots(): void
    {
        $source = $this->source();
        $source->update(['discovery' => [
            'type' => 'listing', 'start_urls' => ['https://dev.test/projects'],
            'link_selector' => '.card a', 'next_selector' => '.pager a.next', 'include' => '/unit/',
        ]]);
        $this->pages = [
            'https://dev.test/projects' => '<div class="card"><a href="/unit/1">1</a></div><div class="card"><a href="unit/2">2</a></div><div class="card"><a href="/private/unit/9">x</a></div><div class="pager"><a class="next" href="/projects?page=2">next</a></div>',
            'https://dev.test/projects?page=2' => '<div class="card"><a href="https://dev.test/unit/3?utm_source=x#top">3</a></div>',
            'https://dev.test/unit/1' => $this->unitPage('A', '300,000', 1),
            'https://dev.test/unit/2' => $this->unitPage('B', '300,000', 1),
            'https://dev.test/unit/3' => $this->unitPage('C', '300,000', 1),
        ];
        $run = app(ScrapeRunner::class)->runSync($source);
        $this->assertSame(4, $run->urls_found);       // /private/unit/9 found but…
        $this->assertSame(3, $run->items_new);        // …blocked by robots.txt
        $this->assertTrue(ScrapedItem::where('url', 'https://dev.test/unit/3')->exists());
    }

    public function test_json_ld_and_heuristics(): void
    {
        $html = <<<'HTML'
<html><head><script type="application/ld+json">
{"@context":"https://schema.org","@graph":[{"@type":"WebPage","name":"x"},
 {"@type":"Product","name":"Sea View Villa","description":"<p>Lovely villa</p>","image":["/v1.jpg","https://cdn.test/v2.jpg"],
  "offers":{"@type":"Offer","price":"1250000","priceCurrency":"EUR"}}]}
</script></head><body>
<table><tr><th>Bedrooms</th><td>4</td></tr><tr><th>Plot</th><td>650 m2</td></tr><tr><th>Completion</th><td>Q2 2027</td></tr></table>
<iframe src="https://www.google.com/maps/embed?pb=!1m18!2d32.4245!3d34.7720!2m3"></iframe>
</body></html>
HTML;
        $d = app(Extractor::class)->extract($html, 'https://dev.test/villa', []);
        $this->assertSame('Sea View Villa', $d['title']);
        $this->assertEquals(1250000, $d['price']);
        $this->assertSame(4, $d['bedrooms']);
        $this->assertEquals(650, $d['area_plot']);
        $this->assertSame('2027-06-30', $d['completion_date']);
        $this->assertSame(['https://dev.test/v1.jpg', 'https://cdn.test/v2.jpg'], $d['images']);
        $this->assertEqualsWithDelta(34.7720, $d['lat'], 0.0001);
        $this->assertEqualsWithDelta(32.4245, $d['lng'], 0.0001);
    }

    public function test_number_parsing(): void
    {
        foreach ([
            '€ 1.250.000' => 1250000, '1,250,000.50' => 1250000.5, '350 000 EUR' => 350000,
            '121 m²' => 121, '95,5 m2' => 95.5, '€565,000' => 565000, '2' => 2, '0.5' => 0.5,
        ] as $in => $out) {
            $this->assertEquals($out, Normalizer::number($in), $in);
        }
        $this->assertEquals(420000, Normalizer::priceFromText('Bedrooms 2 · Area 85 m² · Price from €420,000 + VAT'));
        $this->assertEquals(1200000, Normalizer::priceFromText('from EUR 1.2m'));
    }

    public function test_run_now_button_runs_without_queue_worker(): void
    {
        $source = $this->source();
        $this->pages = [
            'https://dev.test/sitemap.xml' => $this->sitemap(['https://dev.test/unit/1']),
            'https://dev.test/unit/1' => $this->unitPage('A', '300,000', 1),
        ];
        $this->actingAs(\App\Models\User::where('is_admin', true)->first())
            ->post("/admin/sources/{$source->id}/run")->assertRedirect();
        $this->app->terminate();   // after-response jobs run here
        $this->assertSame('success', $source->runs()->first()->status);
        $this->assertSame(1, ScrapedItem::where('scrape_source_id', $source->id)->count());
    }

    public function test_gallery_images_without_rules(): void
    {
        $html = <<<'HTML'
<html><head><meta property="og:image" content="/cover.jpg"></head><body>
<header><img src="/logo.png"></header>
<div class="property-gallery">
  <a href="/uploads/p1.jpg" data-fancybox="g"><img src="/uploads/p1-300x200.jpg"></a>
  <a href="/uploads/p2.jpg" data-fancybox="g"><img src="/uploads/p2-300x200.jpg"></a>
</div>
<div class="swiper"><div class="swiper-slide" style="background-image:url('/uploads/p3.webp')"></div>
  <img data-src="/uploads/p4.jpg" src="data:image/gif;base64,R0lGOD">
  <img srcset="/uploads/p5-480.jpg 480w, /uploads/p5-1200.jpg 1200w" src="/uploads/p5-480.jpg"></div>
<footer><img src="/footer-badge.jpg"></footer>
</body></html>
HTML;
        $d = app(Extractor::class)->extract($html, 'https://dev.test/villa', []);
        $this->assertSame([
            'https://dev.test/cover.jpg', 'https://dev.test/uploads/p1.jpg', 'https://dev.test/uploads/p2.jpg',
            'https://dev.test/uploads/p3.webp', 'https://dev.test/uploads/p4.jpg', 'https://dev.test/uploads/p5-1200.jpg',
        ], $d['images']);
    }

    public function test_construction_status_is_normalised(): void
    {
        $this->assertSame('in_progress', Applier::constructionStatus('Under construction'));
        $this->assertSame('completed', Applier::constructionStatus('Ready to move in'));
        $this->assertSame('planned', Applier::constructionStatus('Off-plan'));
        $this->assertNull(Applier::constructionStatus('Buying any apartment, even small 1 bedroom type, involves the following'));
    }

    public function test_tightened_filters_reject_old_pending_items(): void
    {
        $source = $this->source();
        $this->pages = [
            'https://dev.test/sitemap.xml' => $this->sitemap(['https://dev.test/unit/1', 'https://dev.test/unit/page-2']),
            'https://dev.test/unit/1' => $this->unitPage('A', '300,000', 1),
            'https://dev.test/unit/page-2' => $this->unitPage('Listing', '1', 1),
        ];
        $runner = app(ScrapeRunner::class);
        $runner->runSync($source);
        $this->assertSame(2, ScrapedItem::where('state', 'pending')->count());

        $source->update(['discovery' => $source->discovery + ['exclude' => '#/page-\\d+/?$#']]);
        $runner->runSync($source->fresh());
        $this->assertSame('rejected', ScrapedItem::where('url', 'https://dev.test/unit/page-2')->value('state'));
        $this->assertSame('pending', ScrapedItem::where('url', 'https://dev.test/unit/1')->value('state'));
    }

    public function test_aristo_preset_extracts_unit_specs(): void
    {
        $source = ScrapeSource::whereHas('developer', fn ($q) => $q->where('slug', 'aristo'))->firstOrFail();
        $html = <<<'HTML'
<html><head><title>Aster Gardens Villas - Villa No. 5 - Aristo Developers</title></head><body>
<nav><a href="/areas">Areas</a></nav>
<h1>Aster Gardens Villas - Villa No. 5</h1>
<div class="slider"><img src="https://aristodevelopers.com/storage/aristo/projects/2025/05/13/01_Front.jpg"><img src="https://aristodevelopers.com/storage/aristo/projects/2025/05/13/04_Back.jpg"></div>
<ul class="details">
 <li><span>Unit No.:</span> <strong>V5</strong></li>
 <li><span>Type:</span> <strong>Villa</strong></li>
 <li><span>Area:</span> <strong>Paphos</strong></li>
 <li><span>Location:</span> <strong>citycentre/seaside</strong></li>
 <li><span>Bedrooms:</span> <strong>3</strong></li>
 <li><span>Price:</span> <strong>-</strong></li>
 <li><span>Status:</span> <strong>Sold</strong></li>
 <li><span>Design Type:</span> <strong>Type A</strong></li>
 <li><span>Construction Stage:</span> <strong>Off Plan</strong></li>
 <li><span>Plot size:</span> <strong>295.18 m2</strong></li>
</ul>
<ul class="areas">
 <li><span>Total covered area:</span> <strong>204.33 m2</strong></li>
 <li><span>Internal covered area:</span> <strong>148.41 m2</strong></li>
 <li><span>Covered verandas / Terraces:</span> <strong>75.00 m2</strong></li>
 <li><span>Ground Floor Covered Verandas:</span> <strong>19.68 m2</strong></li>
</ul>
<p>Other projects from €250,000</p>
</body></html>
HTML;
        $d = app(Extractor::class)->extract($html, 'https://www.aristodevelopers.com/properties/aster-gardens-villa-no-5', $source->extraction);
        $this->assertSame('Aster Gardens Villas - Villa No. 5', $d['title']);
        $this->assertSame('Aster Gardens Villas', $d['project']);
        $this->assertArrayNotHasKey('price', $d);
        $this->assertSame(3, $d['bedrooms']);
        $this->assertEquals(204.33, $d['area_covered']);
        $this->assertEquals(75, $d['area_veranda']);
        $this->assertEquals(295.18, $d['area_plot']);
        $this->assertArrayNotHasKey('floor', $d);
        $this->assertSame('Paphos', $d['city']);
        $this->assertSame('Villa', $d['type']);
        $this->assertSame('sold', $d['sale_status']);
        $this->assertSame('Off Plan', $d['construction_status']);
        $this->assertCount(2, $d['images']);

        $this->assertTrue(app(\App\Scraping\Discovery::class)->matches('https://www.aristodevelopers.com/properties/aster-gardens-villa-no-5', $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://www.aristodevelopers.com/property/aster-gardens', $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://www.aristodevelopers.com/properties/temp-name-in-unknown', $source->discovery));
    }

    public function test_admin_delete_also_redirects_and_project_redirects(): void
    {
        $this->withoutVite();
        $dev = Developer::where('slug', '477-property-gallery')->first();
        $p = Property::create(['country_id' => $dev->country_id, 'developer_id' => $dev->id, 'title' => ['en' => 'X'], 'slug' => 'x', 'status' => 'published']);
        $p->delete();
        $this->get("/cyprus/uk/property/{$p->id}-x")->assertRedirect('/cyprus/uk/properties/developers/477-property-gallery');

        $proj = \App\Models\Project::create(['country_id' => $dev->country_id, 'developer_id' => null, 'city_id' => City::where('slug->en', 'limassol')->value('id'), 'name' => ['en' => 'P'], 'slug' => 'p', 'status' => 'published']);
        $proj->delete();
        $this->get("/cyprus/en/project/{$proj->id}-p")->assertStatus(301)->assertRedirect('/cyprus/en/city/limassol');
    }

    public function test_stop_a_running_scrape(): void
    {
        $source = \App\Models\ScrapeSource::first();
        $item = \App\Models\ScrapedItem::create(['scrape_source_id' => $source->id, 'url' => 'https://x.test/a', 'url_hash' => sha1('https://x.test/a'), 'state' => 'approved', 'data' => [], 'data_hash' => 'h']);
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now(), 'urls_found' => 10, 'pages_fetched' => 3]);

        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get("/admin/runs/{$run->id}")->assertOk()->assertSee('■ Stop', false);
        $this->post("/admin/runs/{$run->id}/stop")->assertRedirect();

        $run->refresh();
        $this->assertSame('cancelled', $run->status);
        $this->assertStringContainsString('Stopped by', $run->log);
        $this->assertSame('cancelled', $source->fresh()->last_status);

        // queued pages of the stopped run do nothing; the "finish" step doesn't mark anything missing
        \Illuminate\Support\Facades\Http::fake();
        app(\App\Scraping\ScrapeRunner::class)->processUrls($run, ['https://x.test/b']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        (new \App\Jobs\FinishScrapeRun($run->id))->handle(app(\App\Scraping\ScrapeRunner::class));
        $this->assertSame(0, $item->fresh()->missing_count);
        $this->assertSame('cancelled', $run->fresh()->status);
    }
}
