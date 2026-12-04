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
            '/cyprus/ru/properties/villy-doma/chloraka-rus', '/cyprus/ru/city/eroskipu',
            '/cyprus/uk/properties/kvartyry/pafos-ukr', '/cyprus/uk/properties/villy-ukr/eroskipou', '/cyprus/uk/blog',
            '/kz/ru', '/kz/ru/properties/kvartiry/astana', '/kz/ru/properties/developers/607-bi-group', '/kz/ru/blog',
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
    }

    public function test_business_directory_redirects_to_market_home(): void
    {
        \App\Models\Business::create(['country_id' => 2, 'name' => 'Manty House', 'slug' => 'manty-house', 'category' => 'Манты', 'category_slug' => 'manty']);
        foreach ([
            '/cyprus/ru/business' => '/cyprus/ru', '/cyprus/ru/business/barbershopy' => '/cyprus/ru',
            '/cyprus/uk/business/santehniki' => '/cyprus/uk', '/cyprus/en/offline-business' => '/cyprus/en',
            '/cyprus/en/offline-business/yoga-studios' => '/cyprus/en', '/cyprus/en/offline-business/plumbers/123-some-firm' => '/cyprus/en',
            '/cyprus/en/business/plumbers' => '/cyprus/en', '/kz/ru/business' => '/kz/ru', '/kz/ru/business/manty' => '/kz/ru',
            '/kz/ru/business/himchistki?page=2' => '/kz/ru',
        ] as $from => $to) {
            $this->get($from)->assertStatus(301)->assertRedirect($to);
        }
        $this->get('/cyprus/en')->assertDontSee('/offline-business', false);
    }
}
