<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Post;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SeoFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
        Cache::flush();
        config(['app.url' => 'http://localhost']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
    }

    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true, flags: JSON_THROW_ON_ERROR), $m[1]);
    }

    public function test_property_structured_data_is_valid_json_with_context_and_breadcrumbs(): void
    {
        $p = Property::visible()->first();
        $html = $this->get('/cyprus/en/property/' . $p->routeSlug())->assertOk()->getContent();

        $this->assertStringNotContainsString('contextArgs', $html);
        $ld = collect($this->jsonLd($html))->keyBy('@type');
        $this->assertSame('https://schema.org', $ld['Product']['@context']);
        $this->assertSame($p->tr('title'), $ld['Product']['name']);
        $this->assertSame('BreadcrumbList', $ld['BreadcrumbList']['@type']);
        $this->assertSame(1, $ld['BreadcrumbList']['itemListElement'][0]['position']);
    }

    public function test_project_has_product_with_aggregate_offer_and_gallery_alts(): void
    {
        $proj = Project::visible()->whereNotNull('price_from')->first();
        $html = $this->get('/cyprus/en/project/' . $proj->routeSlug())->assertOk()->getContent();
        $ld = collect($this->jsonLd($html))->keyBy('@type');
        $this->assertSame('AggregateOffer', $ld['Product']['offers']['@type']);
        $this->assertStringNotContainsString(' alt="" ', $html);
    }

    public function test_home_has_organization_and_website(): void
    {
        $ld = $this->jsonLd($this->get('/cyprus/en')->getContent());
        $types = collect($ld[0]['@graph'] ?? [])->pluck('@type')->all();
        $this->assertSame(['Organization', 'WebSite'], $types);
    }

    public function test_every_page_has_canonical_x_default_and_og_image(): void
    {
        foreach (['/cyprus/en/projects', '/cyprus/en/developers', '/cyprus/en/blog', '/cyprus/uk/projects?page=2&city=3'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $path = explode('?', $url)[0];
            $this->assertMatchesRegularExpression('#<link rel="canonical" href="http://localhost' . preg_quote($path, '#') . '(\?page=2)?">#', $html, $url);
            $this->assertStringContainsString('hreflang="x-default" href="http://localhost/cyprus/en', $html, $url);
            $this->assertStringContainsString('property="og:image"', $html, $url);
        }
        $this->get('/cyprus/uk/projects?page=2&city=3')->assertSee('<link rel="canonical" href="http://localhost/cyprus/uk/projects?page=2">', false);

        // static pages: one address per language, hreflang for the languages that have the page
        $html = $this->get('/cyprus/en/articles/about-us')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost/en/articles/about-us">', $html);
        $this->assertStringContainsString('hreflang="uk" href="http://localhost/uk/articles/about-us"', $html);
        $this->assertStringContainsString('content="http://localhost/images/og-default.png"', $html);
        $this->assertFileExists(public_path('images/og-default.png'));
    }

    public function test_hreflang_uses_each_languages_own_city_and_type_slugs(): void
    {
        $apt = PropertyType::whereSlug('apartments')->first();
        $lim = City::whereSlug('limassol')->first();
        $html = $this->get('/cyprus/en/properties/apartments/limassol')->assertOk()->getContent();

        foreach (['uk', 'ru'] as $l) {
            $href = 'http://localhost/cyprus/' . $l . '/properties/' . $apt->slugFor($l) . '/' . $lim->slugFor($l);
            $this->assertStringContainsString('hreflang="' . $l . '" href="' . $href . '"', $html);
            $this->get($href)->assertOk();
        }
    }

    public function test_empty_market_catalogue_is_noindex_and_left_out_of_the_sitemap(): void
    {
        $this->get('/kz/ru')->assertOk()->assertSee('<meta name="robots" content="noindex,follow">', false);
        $this->get('/cyprus/en')->assertOk()->assertDontSee('noindex', false);

        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringNotContainsString('<loc>http://localhost/kz/ru</loc>', $xml);
        $this->assertStringContainsString('<loc>http://localhost/cyprus/en/properties/apartments/limassol</loc>', $xml);
    }

    public function test_global_posts_have_one_canonical_address(): void
    {
        $cy = Country::where('code', 'cyprus')->first();
        $kz = Country::where('code', 'kz')->first();
        Post::create(['locale' => 'ru', 'country_id' => null, 'title' => 'Пафос', 'slug' => 'pafos-guide', 'body' => '<p>x</p>', 'published_at' => now()->subDay()]);
        Post::create(['locale' => 'ru', 'country_id' => $cy->id, 'title' => 'Кипр', 'slug' => 'cy-only', 'body' => '<p>x</p>', 'published_at' => now()->subDay()]);

        $this->get('/kz/ru/blog/pafos-guide')->assertOk()->assertSee('<link rel="canonical" href="http://localhost/cyprus/ru/blog/pafos-guide">', false);
        $this->get('/kz/ru/blog/cy-only')->assertRedirect('http://localhost/cyprus/ru/blog/cy-only');

        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('/cyprus/ru/blog/pafos-guide<', $xml);
        $this->assertStringNotContainsString('/kz/ru/blog/pafos-guide', $xml);
        $this->assertNotNull($kz);
    }

    public function test_trailing_slash_redirects(): void
    {
        // (the test client trims a bare trailing slash itself, so that case goes straight through the middleware)
        $res = (new \App\Http\Middleware\CanonicalHost)->handle(\Illuminate\Http\Request::create('https://spiti.estate/cyprus/en/properties/'), fn () => response('next'));
        $this->assertSame(301, $res->getStatusCode());
        $this->assertSame('https://spiti.estate/cyprus/en/properties', $res->headers->get('Location'));
        $res = (new \App\Http\Middleware\CanonicalHost)->handle(\Illuminate\Http\Request::create('https://spiti.estate/cyprus/en/properties/?page=2'), fn () => response('next'));
        $this->assertSame('https://spiti.estate/cyprus/en/properties?page=2', $res->headers->get('Location'));
        $this->assertStringContainsString('Sitemap: https://spiti.estate/sitemap.xml', file_get_contents(public_path('robots.txt')));
    }

    public function test_developer_page_shows_12_projects_and_a_link_to_all(): void
    {
        $dev = Developer::where('slug', '477-property-gallery')->first();
        $tpl = Project::where('developer_id', $dev->id)->first();
        for ($i = 0; $i < 14; $i++) {
            $copy = $tpl->replicate();
            $copy->slug = 'extra-' . $i;
            $copy->save();
        }
        $total = Project::visible()->where('developer_id', $dev->id)->count();

        $res = $this->get('/cyprus/en/properties/developers/' . $dev->slug)->assertOk();
        $html = $res->getContent();
        $this->assertCount(12, $res->viewData('projects'));
        $this->assertSame($total, $res->viewData('projectsTotal'));
        $this->assertStringContainsString('/cyprus/en/projects?developer=' . $dev->id, $html);
        $this->get('/cyprus/en/projects?developer=' . $dev->id)->assertOk()->assertSee($tpl->tr('name'));
        $this->assertGreaterThan(12, $total);
    }

    public function test_home_city_counts_leave_out_sold_and_priced_homes_come_first(): void
    {
        $lim = City::whereSlug('limassol')->first();
        $available = Property::available()->where('city_id', $lim->id)->count();
        Property::visible()->where('city_id', $lim->id)->first()->update(['sale_status' => 'sold']);
        $office = Property::available()->first()->replicate();
        $office->title = ['en' => 'Heart — Unit Office A601'];
        $office->slug = 'heart-office';
        $office->price = 9999999;
        $office->is_featured = true;
        $office->save();
        $available = Property::available()->where('city_id', $lim->id)->count() + 1; // +1: the one just sold

        $home = $this->get('/cyprus/en')->assertOk();
        $cities = $home->viewData('cities');
        $this->assertSame($available - 1, $cities->firstWhere('id', $lim->id)->properties_count);

        $latest = $home->viewData('latest');
        $this->assertFalse($latest->contains(fn ($p) => str_contains($p->tr('title'), 'Office')));
        $firstUnpriced = $latest->search(fn ($p) => ! $p->price);
        if ($firstUnpriced !== false) {
            $this->assertTrue($latest->slice($firstUnpriced)->every(fn ($p) => ! $p->price));
        }
    }
}
