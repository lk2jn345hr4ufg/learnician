<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Property;
use App\Models\ScrapedItem;
use App\Models\ScrapeSource;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    public function test_legacy_urls_keep_working(): void
    {
        $p = Property::first();
        foreach ([
            '/', '/cyprus/en', '/cyprus/uk', '/cyprus/ru/properties', '/cyprus/en/properties/apartments',
            '/cyprus/en/properties/apartments/limassol', '/cyprus/ru/properties/new-build-villas/peyia-ru',
            '/cyprus/uk/city/pafos-ukr', '/cyprus/en/city/paphos-en', '/cyprus/en/developers/paphos',
            '/cyprus/en/properties/developers/477-property-gallery', '/cyprus/en/properties/developers/inex',
            "/cyprus/en/property/{$p->id}-{$p->slug}", '/cyprus/en/blog',
            '/en/articles/about-us', '/ru/articles/contact-us', '/kz/ru', '/kz/ru/city/almaty', '/sitemap.xml',
            '/cyprus/en/projects',
        ] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/cyprus/en/property/{$p->id}-old-slug")->assertRedirect("/cyprus/en/property/{$p->id}-{$p->slug}");
        $this->get('/kz/en')->assertRedirect('/kz/ru');
        $this->get('/cyprus/en/properties/castles')->assertNotFound();
    }

    public function test_filters_and_off_market_hidden(): void
    {
        $this->get('/cyprus/en/properties?beds=4')->assertSee('€890,000')->assertDontSee('€565,000');
        $this->get('/cyprus/en/properties?price_max=500000&sort=price_asc')->assertSeeInOrder(['€389,000', '€455,000', '€495,000']);

        $p = Property::where('price', 565000)->first();
        $p->update(['sale_status' => 'off_market']);
        $this->get('/cyprus/en/properties')->assertDontSee('€565,000');
        $this->get("/cyprus/en/property/{$p->routeSlug()}")->assertOk()->assertSee('no longer offered')->assertSee('noindex', false);
    }

    public function test_translations(): void
    {
        $this->get('/cyprus/uk/properties')->assertSee('Нерухомість на продаж');
        $this->get('/cyprus/ru/properties')->assertSee('Недвижимость на продажу');
        $this->get('/cyprus/ru/properties/new-build-villas')->assertSee('Вилла: Sea View Villa in Peyia');
    }

    public function test_lead_form(): void
    {
        $p = Property::first();
        $this->post('/cyprus/en/lead', ['name' => 'Ann', 'phone' => '+357 99 000000', 'subject_type' => 'property', 'subject_id' => $p->id])
            ->assertRedirect();
        $this->assertSame($p->id, Lead::first()->subject->id);
    }

    public function test_admin_requires_login_and_moderation_works(): void
    {
        $this->get('/admin/moderation')->assertRedirect('/login');
        $admin = User::where('is_admin', true)->first();

        $source = ScrapeSource::where('entity', 'property')->first();
        $item = ScrapedItem::create([
            'scrape_source_id' => $source->id, 'url' => 'https://x.test/a', 'url_hash' => sha1('https://x.test/a'), 'state' => 'pending',
            'data' => ['title' => 'Townhouse 5 in Chloraka', 'price' => 410000, 'bedrooms' => 3, 'source_url' => 'https://x.test/a'],
        ]);
        $this->actingAs($admin);
        foreach (['/admin/moderation', "/admin/moderation/{$item->id}", '/admin/changes', '/admin/sources', "/admin/sources/{$source->id}",
            "/admin/sources/{$source->id}/edit", '/admin/sources/create', '/admin/properties', '/admin/properties/create',
            '/admin/properties/1/edit', '/admin/projects', '/admin/developers', '/admin/cities', '/admin/posts/create', '/admin/pages', '/admin/leads'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post("/admin/moderation/{$item->id}/approve", ['publish' => 1])->assertRedirect();
        $prop = $item->fresh()->target;
        $this->assertSame('published', $prop->status);
        $this->assertSame('chloraka', $prop->city->slug['en']);
        $this->assertSame('townhouses', $prop->type->slug['en']);
        $this->get("/cyprus/en/property/{$prop->routeSlug()}")->assertOk()->assertSee('€410,000');

        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/admin/moderation')->assertForbidden();
    }

    public function test_type_city_links_block(): void
    {
        $this->get('/cyprus/en/properties')
            ->assertSee('Browse by type and city')
            ->assertSee('/cyprus/en/properties/apartments/limassol', false)
            ->assertSee('/cyprus/en/properties/new-build-villas/peyia', false)
            ->assertDontSee('/cyprus/en/properties/apartments/peyia', false);          // no listings there → no link
        $this->get('/cyprus/ru/properties/villy-doma')
            ->assertSee('/cyprus/ru/properties/villy-doma/peyia-ru', false)
            ->assertDontSee('/cyprus/ru/properties/kvartiry/limassol-ru', false);       // only this type's cities
        $this->get('/cyprus/en/city/limassol')->assertSee('Property types in Limassol')->assertSee('/cyprus/en/properties/apartments/limassol', false);
    }

    public function test_more_from_same_developer_block(): void
    {
        $p = Property::whereNotNull('developer_id')->first();
        $dev = $p->developer;
        $others = Property::visible()->where('developer_id', $dev->id)->where('id', '!=', $p->id)->where('sale_status', '!=', 'sold')->get();
        $foreign = Property::where('developer_id', '!=', $dev->id)->first();

        $res = $this->get("/cyprus/en/property/{$p->routeSlug()}")->assertOk();
        if ($others->isEmpty()) {
            $res->assertDontSee('More from '.$dev->name);
            return;
        }
        $res->assertSee('More from '.$dev->name);
        $html = $res->getContent();
        $block = substr($html, strpos($html, 'More from '));
        $block = substr($block, 0, strpos($block, '</section>'));
        $this->assertLessThanOrEqual(3, substr_count($block, 'group card'));
        $this->assertStringNotContainsString("/property/{$p->routeSlug()}\"", $block);
        if ($foreign) {
            $this->assertStringNotContainsString("/property/{$foreign->routeSlug()}\"", $block);
        }
    }

    public function test_cards_link_city_and_developer(): void
    {
        $project = \App\Models\Project::visible()->whereNotNull('city_id')->whereNotNull('developer_id')->first();
        $this->assertNotNull($project);
        $this->get('/cyprus/en/projects')->assertOk()
            ->assertSee('href="'.route('city', $project->city->slugFor()).'"', false)
            ->assertSee('href="'.route('developer', $project->developer->slug).'"', false)
            ->assertSee('href="'.route('project', $project->routeSlug()).'"', false);

        $p = Property::visible()->whereNotNull('city_id')->whereNotNull('developer_id')->first();
        $this->get('/cyprus/en/properties')->assertOk()
            ->assertSee('href="'.route('developer', $p->developer->slug).'"', false);
    }

    public function test_google_tag_manager(): void
    {
        config(['services.gtm' => 'GTM-K25RR92G']);
        $this->get('/cyprus/en')->assertOk()
            ->assertSee("'dataLayer','GTM-K25RR92G'", false)
            ->assertSee('function gtag(){dataLayer.push(arguments);}', false)
            ->assertSee('ns.html?id=GTM-K25RR92G', false);
        config(['services.gtm' => null]);
        $this->get('/cyprus/en')->assertDontSee('googletagmanager', false);
    }
}
