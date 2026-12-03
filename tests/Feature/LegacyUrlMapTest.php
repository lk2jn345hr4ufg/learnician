<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Samples from the old learnician.com URL map (Dec 2026): every old URL must answer 200 or 301 → 200. */
class LegacyUrlMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    public function test_kept_urls(): void
    {
        foreach ([
            '/', '/uk/articles/about-us', '/cyprus/en', '/cyprus/en/properties/houses-for-sale',
            '/cyprus/en/properties/new-build-villas/konia', '/cyprus/en/developers/paphos',
            '/cyprus/en/properties/developers/857-vtorichnaq-nedwizhimost', '/cyprus/en/city/yeroskipou',
            '/cyprus/ru/properties/doma/eroskipu', '/cyprus/ru/properties/kvartiry/limassol-ru', '/cyprus/ru/properties/taunhausy/tala-rus',
            '/cyprus/ru/properties/villy-doma/chloraka-rus', '/cyprus/ru/business', '/cyprus/ru/city/eroskipu',
            '/cyprus/uk/properties/kvartyry/pafos-ukr', '/cyprus/uk/properties/villy-ukr/eroskipou', '/cyprus/uk/blog',
            '/kz/ru', '/kz/ru/properties/kvartiry/astana', '/kz/ru/properties/developers/607-bi-group', '/kz/ru/business', '/kz/ru/blog',
            '/cyprus/en/offline-business',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_redirected_urls(): void
    {
        $this->get('/cyprus/ru/properties/nedvizymost-u-moria')->assertStatus(301)->assertRedirect('/cyprus/ru/properties');
        $this->get('/cyprus/ru/properties/nedvizymost-u-moria/paphos')->assertRedirect('/cyprus/ru/city/paphos');
        $this->get('/kz/ru/properties/apartamenty')->assertRedirect('/kz/ru/properties/kvartiry');
        $this->get('/kz/ru/developers/kazakhstan')->assertRedirect('/kz/ru/developers');
        $this->get('/cyprus/en/offline-business/yoga-studios')->assertRedirect('/cyprus/en/offline-business/yoga-classes');
        // empty category → hub (until businesses are imported)
        $this->get('/kz/ru/business/manty')->assertStatus(301)->assertRedirect('/kz/ru/business');
        $this->get('/cyprus/en/offline-business/plumbers')->assertRedirect('/cyprus/en/offline-business');
    }

    public function test_business_category_page_once_it_has_data(): void
    {
        \App\Models\Business::create(['country_id' => 2, 'name' => 'Manty House', 'slug' => 'manty-house', 'category' => 'Манты', 'category_slug' => 'manty']);
        $this->get('/kz/ru/business/manty')->assertOk()->assertSee('Manty House')->assertSee('Манты');
        $this->get('/kz/ru/business')->assertOk()->assertSee('/kz/ru/business/manty', false);
    }
}
