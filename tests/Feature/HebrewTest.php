<?php

namespace Tests\Feature;

use App\Models\Property;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HebrewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    public function test_hebrew_pages_are_rtl_and_translated(): void
    {
        $p = Property::where('title->en', 'Homer Residences Apartment 303')->first();
        foreach (['/cyprus/he', '/cyprus/he/properties', '/cyprus/he/properties/apartments/limassol', '/cyprus/he/city/paphos-en',
            '/cyprus/he/projects', '/cyprus/he/developers', '/cyprus/he/blog', "/cyprus/he/property/{$p->routeSlug()}",
            '/cyprus/he/properties/developers/477-property-gallery', '/he/articles/about-us'] as $url) {
            $this->get($url)->assertOk()->assertSee('dir="rtl"', false)->assertSee('lang="he"', false);
        }

        $this->get('/cyprus/he/properties')->assertSee('נכסים')->assertSee('hreflang="he"', false);
        // Hebrew city/type names, falling back to English content where no Hebrew text exists
        $this->get('/cyprus/he/properties/apartments/limassol')
            ->assertSee('<title>דירות למכירה בלימסול, קפריסין החל מ־€389,000', false)
            ->assertSee('Homer Residences Apartment 303');
        $this->get('/cyprus/en')->assertSee('dir="ltr"', false)->assertSee('hreflang="he"', false);

        // KZ has no Hebrew → default locale
        $this->get('/kz/he')->assertRedirect('/kz/ru');
    }
}
