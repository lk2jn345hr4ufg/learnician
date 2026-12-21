<?php

namespace Tests\Feature;

use App\Models\MetaTemplate;
use App\Models\Project;
use App\Models\Property;
use App\Models\User;
use App\Support\Meta;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
    }

    private function meta(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match('#<title>(.*?)</title>#s', $html, $t);
        preg_match('#<meta name="description" content="([^"]*)"#', $html, $d);
        preg_match('#<meta property="og:description" content="([^"]*)"#', $html, $og);

        return [
            'title' => html_entity_decode($t[1] ?? '', ENT_QUOTES | ENT_HTML5),
            'description' => html_entity_decode($d[1] ?? '', ENT_QUOTES | ENT_HTML5),
            'og' => html_entity_decode($og[1] ?? '', ENT_QUOTES | ENT_HTML5),
        ];
    }

    public function test_fill_optional_parts_and_tidy(): void
    {
        $tpl = '{name}[ — {type}][ {city_in}][ from {price}]. [Developer: {developer}.] Photos — {site}';
        $this->assertSame('Velaro — Villas in Paphos. Developer: Olias. Photos — Spiti.estate',
            Meta::fill($tpl, ['name' => 'Velaro', 'type' => 'Villas', 'city_in' => 'in Paphos', 'city' => 'Paphos', 'price' => '', 'developer' => 'Olias', 'site' => 'Spiti.estate']));
        $this->assertSame('Velaro. Photos — Spiti.estate',
            Meta::fill($tpl, ['name' => 'Velaro', 'site' => 'Spiti.estate']));
        // title: city already in the listing's name → not repeated
        $this->assertSame('Villa in Paphos — €500,000',
            Meta::fill('{title}[, {city}][ — {price}]', ['title' => 'Villa in Paphos', 'city' => 'Paphos', 'price' => '€500,000'], true));
        $this->assertSame(160, mb_strlen(Meta::limit(str_repeat('word ', 60), 160)) <= 160 ? 160 : 0);
    }

    public function test_property_page(): void
    {
        $p = Property::where('title->en', 'Homer Residences Apartment 303')->first();
        $m = $this->meta("/cyprus/en/property/{$p->routeSlug()}");
        $this->assertSame('Homer Residences Apartment 303, Limassol — €498,000 | Spiti.estate', $m['title']);
        $this->assertStringStartsWith('Apartments for sale in Limassol: 2 bedrooms, 98 m². Price €498,000. Developer: Property Gallery', $m['description']);
        $this->assertSame($m['description'], $m['og']);

        // villa titled "…in Peyia" in RU: city not repeated in the title, locative form in the description
        $v = Property::where('title->en', 'Sea View Villa in Peyia')->first();
        $m = $this->meta("/cyprus/ru/property/{$v->routeSlug()}");
        $this->assertSame('Вилла: Sea View Villa in Peyia — €1,250,000 | Spiti.estate', $m['title']);
        $this->assertStringContainsString('Виллы в продаже в Пейе: 5 спален, 290 м²', $m['description']);
    }

    public function test_category_pages(): void
    {
        $m = $this->meta('/cyprus/en/properties/apartments/limassol');
        $this->assertSame('Apartments for sale in Limassol, Cyprus from €389,000 | Spiti.estate', $m['title']);
        $this->assertStringStartsWith('4 properties: apartments in Limassol, Cyprus, prices from €389,000.', $m['description']);

        $m = $this->meta('/cyprus/ru/properties/villy-doma/peyia-ru');
        $this->assertSame('Виллы в Пейе, Кипр от €640,000 — новостройки | Spiti.estate', $m['title']);
        $this->assertStringStartsWith('3 объекта: виллы в Пейе', $m['description']);

        $m = $this->meta('/cyprus/uk/city/pafos-ukr');
        $this->assertStringStartsWith('Новобудови у Пафосі, Кіпр від €495,000', $m['title']);

        $m = $this->meta('/cyprus/en/properties/apartments');
        $this->assertStringStartsWith('Apartments for sale in Cyprus from €389,000', $m['title']);
        $m = $this->meta('/cyprus/ru/properties');
        $this->assertStringStartsWith('Новостройки на Кипре от €389,000', $m['title']);

        $m = $this->meta('/cyprus/en/properties/developers/477-property-gallery');
        $this->assertStringStartsWith('Property Gallery — new-build projects and prices from €389,000', $m['title']);
        $this->assertStringContainsString('1 project', $m['description']);

        $m = $this->meta('/cyprus/en/projects');
        $this->assertStringStartsWith('New-build projects in Cyprus', $m['title']);

        $project = Project::first();
        $m = $this->meta("/cyprus/en/project/{$project->routeSlug()}");
        $this->assertStringStartsWith('Homer Residences — Apartments in Limassol from €389,000', $m['title']);
        $this->assertStringContainsString('completion june 2027', mb_strtolower($m['description']));
    }

    public function test_category_h1_names_the_country(): void
    {
        $this->get('/cyprus/en/properties/new-build-villas/peyia')->assertOk()->assertSee('<h1 class="text-3xl font-extrabold tracking-tight text-slate-900">Villas in Peyia, Cyprus</h1>', false);
        $this->get('/cyprus/en/properties/apartments')->assertOk()->assertSee('Apartments in Cyprus</h1>', false);
        $this->get('/cyprus/en/city/paphos-en')->assertOk()->assertSee('Paphos, Cyprus</h1>', false);
        $this->get('/cyprus/ru/properties/villy-doma/peyia-ru')->assertOk()->assertSee(', Кипр</h1>', false);
    }

    public function test_pagination_suffix(): void
    {
        $m = $this->meta('/cyprus/en/properties?page=2');
        $this->assertStringContainsString('— page 2', $m['title']);
    }

    public function test_admin_templates_and_listing_override(): void
    {
        $admin = User::where('is_admin', true)->first();
        $this->actingAs($admin)->get('/admin/seo/meta')->assertOk()->assertSee('Property page');
        $this->get('/admin/seo/meta?type=type_city')->assertOk()->assertSee('Apartments for sale in Limassol, Cyprus');

        $this->post('/admin/seo/meta/type_city', ['templates' => ['en' => ['title' => 'Buy {type_lc} {city_in}', 'description' => '']]])->assertRedirect();
        $this->assertSame('Buy apartments in Limassol | Spiti.estate', $this->meta('/cyprus/en/properties/apartments/limassol')['title']);
        // description stays default; other languages untouched
        $this->assertStringStartsWith('4 properties', $this->meta('/cyprus/en/properties/apartments/limassol')['description']);

        $this->post('/admin/seo/meta/type_city', ['templates' => ['en' => ['title' => '', 'description' => '']]])->assertRedirect();
        $this->assertSame(0, MetaTemplate::count());
        $this->assertSame('Apartments for sale in Limassol, Cyprus from €389,000 | Spiti.estate', $this->meta('/cyprus/en/properties/apartments/limassol')['title']);

        $p = Property::where('title->en', 'Homer Residences Apartment 303')->first();
        $p->update(['meta_title' => ['en' => 'Hand-written: {title} for {price}'], 'meta_description' => ['en' => '', 'ru' => 'Только RU']]);
        $m = $this->meta("/cyprus/en/property/{$p->routeSlug()}");
        $this->assertSame('Hand-written: Homer Residences Apartment 303 for €498,000', $m['title']);
        $this->assertStringStartsWith('Apartments for sale', $m['description']);   // empty EN override → template, RU text not borrowed
    }
}
