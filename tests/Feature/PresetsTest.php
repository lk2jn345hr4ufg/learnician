<?php

namespace Tests\Feature;

use App\Models\ScrapeSource;
use App\Scraping\Discovery;
use App\Scraping\Extractor;
use App\Scraping\Normalizer;
use App\Scraping\Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Checks the per-developer presets against real URL shapes / labels seen on their sites. */
class PresetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function source(string $developerSlug): ScrapeSource
    {
        return ScrapeSource::whereHas('developer', fn ($q) => $q->where('slug', $developerSlug))->firstOrFail();
    }

    public static function urls(): array
    {
        return [
            ['443-pafilia', 'https://www.pafilia.com/properties/all/paphos/minthis-villas/2-bedroom-aura-villa/', true],
            ['443-pafilia', 'https://www.pafilia.com/properties/all/athens/iliso-suites/2-bedroom-apartment-304/', false],
            ['443-pafilia', 'https://www.pafilia.com/ru/property/', false],
            ['648-leptos-estate', 'https://www.leptosestates.com/properties/3-bedroom-gardens-flat-405-block-3-phase-10-venus-gardens-resort/', true],
            ['648-leptos-estate', 'https://www.leptosestates.com/de/properties/3-bedroom-apartment-405-block-3-phase-10-venus-gardens/', false],
            ['648-leptos-estate', 'https://www.leptosestates.com/properties/agios-theodoros-plot/', false],
            ['inex', 'https://inex-group.com/units/morea-villa-1', true],
            ['inex', 'https://inex-group.com/projects/morea', false],
            ['602-aristodemou-developers', 'https://aristodemou-developers.com/property-4824/3-bedroom-apartment-for-sale-in-universal-paphos-with-communal-pool', true],
            ['602-aristodemou-developers', 'https://aristodemou-developers.com/property-4885/long-term-rent-3-bedroom-apartment-in-paphos-universal', false],
            ['745-olias-homes', 'https://www.oliashomes.com/en/properties/velaro', true],
            ['745-olias-homes', 'https://www.oliashomes.com/en/properties/villas', false],
            ['745-olias-homes', 'https://www.oliashomes.com/de/objekte/velaro', false],
            ['760-domenica-group', 'https://www.domenicagroup.com/portfolio/la-bella', true],
            ['760-domenica-group', 'https://www.domenicagroup.com/il/portfolio/waterside', false],
            ['963-korantina-homes', 'https://korantinahomes.com/projects/soho-resort/', true],
            ['963-korantina-homes', 'https://korantinahomes.com/projects/', false],
            ['332-medousa', 'https://medousadevelopers.com/en/project/amara-homes', true],
            ['332-medousa', 'https://medousadevelopers.com/de/project/golden-hills', false],
            ['608-island-blue', 'https://www.islandbluecyprus.com/projects/aurora', true],
            ['608-island-blue', 'https://www.islandbluecyprus.com/projects/search:category-current-projects', false],
            ['992-kuutio-homes', 'https://kuutiohomes.com/portfolio/el-pez/', true],
            ['696-lemon-maria-developers', 'https://lemonmaria.com/property/iris-court/', true],
            ['901-prospecta-development', 'https://prospectadevelopment.com/development/the-avenue-residences/', true],
            ['901-prospecta-development', 'https://prospectadevelopment.com/ru/development/the-avenue-residences-ru/', false],
            ['901-prospecta-development', 'https://prospectadevelopment.com/development/', false],
            ['880-amandi-homes', 'https://www.amandihomes.com/santa-monica-villas', true],
            ['880-amandi-homes', 'https://www.amandihomes.com/copy-of-iocasti-villas', false],
            ['880-amandi-homes', 'https://www.amandihomes.com/privacy-policy', false],
        ];
    }

    /** @dataProvider urls */
    #[\PHPUnit\Framework\Attributes\DataProvider('urls')]
    public function test_url_filters(string $dev, string $url, bool $expected): void
    {
        $this->assertSame($expected, app(Discovery::class)->matches($url, $this->source($dev)->discovery), $url);
    }

    public function test_all_presets_have_valid_regexes(): void
    {
        foreach (ScrapeSource::all() as $s) {
            foreach (['include', 'exclude'] as $k) {
                if (! empty($s->discovery[$k])) {
                    $this->assertNotFalse(@preg_match(Discovery::regex($s->discovery[$k]), ''), "{$s->name} {$k}");
                }
            }
        }
    }

    public function test_pafilia_unit(): void
    {
        $html = '<h1>2-Bedroom Apartment, 3rd Floor</h1><ul class="details">
            <li><strong>Property ID:</strong> <span>104</span></li><li><strong>Price:</strong> <span>€380,000</span></li>
            <li><strong>Property Size:</strong> <span>95 sqm</span></li><li><strong>Bedrooms:</strong> <span>2</span></li>
            <li><strong>Bathrooms:</strong> <span>2</span></li><li><strong>Property Status:</strong> <span>For Sale</span></li></ul>';
        $d = app(Extractor::class)->extract($html, 'https://www.pafilia.com/properties/all/paphos/elysia-blu/2-bedroom-apartment-304/', $this->source('443-pafilia')->extraction);
        $this->assertEquals(380000, $d['price']);
        $this->assertEquals(95, $d['area_covered']);
        $this->assertSame(2, $d['bedrooms']);
        $this->assertSame('available', $d['sale_status']);
        $this->assertSame('Elysia Blu', $d['project']);
        $this->assertSame('Paphos', $d['city']);
        $this->assertSame(3, $d['floor']);
    }

    public function test_leptos_unit(): void
    {
        $html = '<h1>3 Bedroom Gardens Flat 405</h1><div class="specs">
            <div><span>Price</span><b>€ 635000</b> PLUS VAT</div><div><span>Location</span><b>Chloraka, Paphos, Cyprus</b></div>
            <div><span>Status</span><b>FOR SALE</b></div><div><span>Type</span><b>Apartments / Penthouses</b></div>
            <div><span>Bedroom</span><b>3</b></div><div><span>Bathroom</span><b>2</b></div>
            <div><span>Total Covered Area</span><b>128.39 m2</b></div><div><span>Project</span><b>Venus Gardens Resort</b></div></div>
            <div class="gallery"><img src="https://www.leptosestates.com/wp-content/uploads/2023/05/05-scaled-1620x1080.jpg"></div>';
        $d = app(Extractor::class)->extract($html, 'https://www.leptosestates.com/properties/x/', $this->source('648-leptos-estate')->extraction);
        $this->assertEquals(635000, $d['price']);
        $this->assertSame(3, $d['bedrooms']);
        $this->assertEquals(128.39, $d['area_covered']);
        $this->assertSame('Venus Gardens Resort', $d['project']);
        $this->assertSame('Chloraka, Paphos, Cyprus', $d['city']);
        $this->assertContains('https://www.leptosestates.com/wp-content/uploads/2023/05/05-scaled.jpg', $d['images']);
    }

    public function test_inex_project_from_url(): void
    {
        $d = app(Extractor::class)->extract('<h1>Morea Villa 1</h1><p>Bedrooms 3</p>', 'https://inex-group.com/units/morea-villa-1', $this->source('inex')->extraction);
        $this->assertSame('Morea', $d['project']);
        $d = app(Extractor::class)->extract('<h1>x</h1>', 'https://inex-group.com/units/navie-apartment-101-b', $this->source('inex')->extraction);
        $this->assertSame('Navie', $d['project']);
    }

    private function domenicaPage(): string
    {
        $fact = fn ($k, $v) => "<div><dt>$k</dt><dd>$v</dd></div>";
        $unit = fn ($name, $status, array $facts) => '<article class="studio-unit-card"><header><div><p class="studio-label">Residence</p><h3>' . $name . '</h3></div><span class="studio-unit-status">' . $status . '</span></header><dl class="studio-unit-facts">'
            . implode('', array_map(fn ($f) => "<div><dt class=\"" . ($f[0] === 'Unit specification' ? 'sr-only' : '') . "\">{$f[0]}</dt><dd>{$f[1]}</dd></div>", $facts)) . '</dl></article>';
        $img = fn ($h) => "https://www.domenicagroup.com/migrated-pages/$h.jpg";
        $ld = json_encode(['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'WebPage', 'name' => 'Lofos Heights', 'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $img('cover1')]],
            ['@type' => 'Organization', 'name' => 'Domenica Group'],
            ['@type' => 'Place', 'name' => 'Lofos Heights', 'image' => [$img('g1'), $img('g2'), $img('g3')]],
        ]], JSON_UNESCAPED_SLASHES);
        $specs = [['Unit specification', '3+1 Bed'], ['Unit specification', '4 Bath + WC'], ['Cov. Area', '310 m2'], ['Unc. Area', '15 m2'], ['Total Area', '325 m2'], ['Plot Area', '635 m2'], ['Unit specification', 'Swimming pool']];

        return '<html><head><title>Lofos Heights | Domenica Group</title><meta property="og:image" content="' . $img('cover1') . '">
<script type="application/ld+json">' . $ld . '</script></head><body>
<nav><a href="/portfolio">Portfolio</a><a href="/blog">Blog</a></nav>
<div class="studio-project-layout"><div class="studio-project-main">
<p class="studio-label">Villas</p><h1>Lofos Heights</h1><p>Tala, Pafos</p><p><span>€1,200mil - €1,250mil</span> <span>Price range</span></p>
<section id="projects" class="studio-content-section"><h2>Overview</h2><p>The project</p>
<p>Lofos Heights is a boutique collection of four detached villas on the hills of Tala, with open views to the sea and the Paphos coastline below.</p>
<p>Each villa has a private swimming pool, landscaped garden and covered parking.</p></section>
<section class="studio-content-section"><img src="' . $img('g1') . '"><img src="' . $img('g2') . '"></section>
<section class="studio-content-section studio-section-availability"><div class="studio-availability"><div class="studio-unit-grid">'
            . $unit('Villa 1', 'Reserved', $specs) . $unit('Villa 2', 'Available For Sale', $specs) . $unit('Villa 3', 'Sold', $specs) . '</div></div></section>
<section class="studio-content-section studio-section-location"><h2>Location</h2><div class="studio-nearby"><dl class="studio-nearby-list">'
            . '<div class="studio-nearby-place"><dt>City Center</dt><dd>11 km</dd></div><div class="studio-nearby-place"><dt>Sea / Beach</dt><dd>7 km</dd></div><div class="studio-nearby-place"><dt>Restaurants</dt><dd>500 m</dd></div>'
            . '</dl></div></section></div>
<aside class="studio-project-aside"><div class="studio-enquiry-card"><dl class="studio-facts">' . $fact('Status', 'For Sale') . $fact('Area', '240-325 Sq meters') . $fact('Location', 'Tala, Pafos') . $fact('Type', 'Villas') . '</dl>
<details class="studio-more-details"><summary>Full project details</summary><dl class="studio-facts">' . $fact('VIllas', '4') . $fact('Construction Stage', 'Under Construction') . $fact('Villa Size', '240-325 Sq meters') . $fact('Price Range', '€1,200mil - €1,250mil') . '</dl></details></div></aside>
</div><section class="studio-content-section"><h2>Other projects</h2><img src="/migrated-pages/other.jpg"></section></body></html>';
    }

    public function test_domenica_project_page(): void
    {
        $source = $this->source('760-domenica-group');
        $url = 'https://www.domenicagroup.com/portfolio/lofos-heights';
        $this->assertTrue(app(\App\Scraping\Discovery::class)->matches($url, $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://www.domenicagroup.com/ru/portfolio/lofos-heights', $source->discovery));

        $d = app(Extractor::class)->extract($this->domenicaPage(), $url, $source->extraction);

        $this->assertSame('Lofos Heights', $d['title']);
        $this->assertSame('Tala, Pafos', $d['city']);
        $this->assertSame('Villas', $d['type']);
        $this->assertEquals(1200000, $d['price']);                                    // "€1,200mil" = 1.2 million
        $this->assertSame(4, $d['units_total']);                                      // "VIllas 4" (sic)
        $this->assertSame('Under Construction', $d['construction_status']);
        $this->assertSame('available', $d['sale_status']);
        $this->assertStringContainsString('boutique collection of four detached villas', $d['description']);
        $this->assertStringContainsString('private swimming pool', $d['description']);
        $this->assertStringNotContainsString('The project', $d['description']);
        $this->assertSame(['City Center', '11 km', 'Sea / Beach', '7 km', 'Restaurants', '500 m'], $d['nearby']);
        $this->assertContains('https://www.domenicagroup.com/migrated-pages/g3.jpg', $d['images']);        // JSON-LD gallery
        $this->assertContains('https://www.domenicagroup.com/migrated-pages/g1.jpg', $d['images']);

        $this->assertCount(3, $d['units']);
        $this->assertEquals(['unit' => 'Villa 1', 'bedrooms' => 3, 'bathrooms' => 4, 'area_covered' => 310, 'area_veranda' => 15, 'area_plot' => 635, 'sale_status' => 'reserved'], $d['units'][0]);
        $this->assertSame('available', $d['units'][1]['sale_status']);
        $this->assertSame('sold', $d['units'][2]['sale_status']);

        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $project = app(\App\Scraping\Applier::class)->approve(app(\App\Scraping\ScrapeRunner::class)->store($source, $run, $url, $d))->fresh();
        $this->assertSame('tala', $project->city->slug['en']);
        $this->assertSame('new-build-villas', $project->type->slug['en']);
        $this->assertSame('in_progress', $project->construction_status);
        $this->assertSame(4, $project->units_total);
        $this->assertSame(3, $project->properties()->count());
        $this->assertSame([['name' => 'City Center', 'distance' => '11 km'], ['name' => 'Sea / Beach', 'distance' => '7 km'], ['name' => 'Restaurants', 'distance' => '500 m']], $project->nearby);
    }

    public function test_price_parsing(): void
    {
        $this->assertEquals(215000, Normalizer::price('€215k'));
        $this->assertEquals(1200000, Normalizer::price('from €1.2m'));
        $this->assertEquals(635000, Normalizer::price('€ 635000 PLUS VAT'));
        $this->assertNull(Normalizer::price('Price on call'));
        $this->assertNull(Normalizer::price('-'));
        $this->assertEquals(1200000, Normalizer::price('€1,200mil - €1,250mil'));
        $this->assertEquals(180000, Normalizer::price('€180k - €400k'));
        $this->assertEquals(2500000, Normalizer::price('€2.5 mil'));
    }

    public function test_full_size_images(): void
    {
        $this->assertSame('https://www.oliashomes.com/properties/velaro-homes/gallery/01.jpg',
            Url::fullSize('https://www.oliashomes.com/_next/image?url=%2Fproperties%2Fvelaro-homes%2Fgallery%2F01.jpg%3Fv%3D1795662109&w=3840&q=75'));
        $this->assertSame('https://static.wixstatic.com/media/ea356a_7b901c~mv2.jpg',
            Url::fullSize('https://static.wixstatic.com/media/ea356a_7b901c~mv2.jpg/v1/fill/w_568,h_421,q_90/ea356a_7b901c~mv2.jpg'));
        $this->assertSame('https://lemonmaria.com/wp-content/uploads/2017/02/20231025_125854-rotated.jpg',
            Url::fullSize('https://lemonmaria.com/wp-content/uploads/2017/02/20231025_125854-rotated-870x420.jpg'));
        $this->assertSame('https://cypruspropertygallery.com/image/catalog/Homer/HOMER.jpg',
            Url::fullSize('https://cypruspropertygallery.com/image/cache/catalog/Homer/HOMER-640x480.jpg'));
        $this->assertSame('https://x.com/a.jpg', Url::fullSize('https://x.com/a.jpg'));
    }

    private function harbourPage(array $rows): string
    {
        $tr = implode('', array_map(fn ($r) => '<tr><td>' . implode('</td><td>', $r) . '</td></tr>', $rows));

        return <<<HTML
<html><head><title>Harbour - Paphos - Kato Paphos - Island Blue Cyprus</title></head><body>
<header><nav><a href="/">Home</a></nav></header>
<h1>Harbour</h1><div class="sub">Paphos - Kato Paphos</div>
<div class="gallery"><a href="/media/project-images/5992-harbour_orig.jpg"><img src="/media-cache/fit-300x200/project-images/5992-harbour_orig.jpg"></a>
<a href="/media/project-images/5996-harbour_orig.jpg"><img src="/media-cache/fit-300x200/project-images/5996-harbour_orig.jpg"></a></div>
<div class="content"><p>Harbour is a contemporary residential development in the heart of Kato Paphos, a short walk from restaurants, shops and the seafront promenade.</p>
<p>It comprises 21 residences and 2 commercial units, with a rooftop communal pool offering unobstructed sea views.</p></div>
<h3>Project Units</h3>
<table><thead><tr><th>Type</th><th>Floor</th><th>Bedrooms</th><th>Bathrooms</th><th>Pool</th><th>Parking</th><th>Availability</th></tr></thead>
<tbody>{$tr}</tbody></table>
<a href="https://www.google.com/maps/dir/?api=1&destination=34.758753,32.412279">Get Directions</a>
<footer><p>© Island Blue. All rights reserved.</p></footer></body></html>
HTML;
    }

    public function test_island_blue_project_units_become_properties(): void
    {
        $source = $this->source('608-island-blue');
        $source->update(['auto_apply_updates' => true]);
        $rows = [
            ['Shop', 'Ground', '-', '-', '-', 'Covered', 'Sold'],
            ['Studio', 'Ground', '-', '1', 'Communal', 'Covered', 'Sold'],
            ['Studio', '1st', '-', '1', 'Communal', 'Covered', 'Sold'],
            ['Apartment', '1st', '1', '1', 'Communal', 'Covered', 'Reserved'],
            ['Apartment', '1st', '2', '1', 'Communal', 'Covered', 'Available'],
            ['Studio', '2nd', '-', '1', 'Communal', 'Covered', 'Sold'],
            ['Apartment', '2nd', '1', '1', 'Communal', 'Covered', 'Available'],
            ['Apartment', '2nd', '3', '2', 'Communal', 'Covered', 'Available'],
        ];
        $url = 'https://www.islandbluecyprus.com/projects/harbour';
        $d = app(Extractor::class)->extract($this->harbourPage($rows), $url, $source->extraction);

        $this->assertSame('Harbour', $d['title']);
        $this->assertSame('Paphos - Kato Paphos', $d['city']);
        $this->assertStringContainsString('rooftop communal pool', $d['description']);
        $this->assertStringNotContainsString('rights reserved', $d['description']);
        $this->assertEqualsWithDelta(34.758753, $d['lat'], 0.00001);
        $this->assertContains('https://www.islandbluecyprus.com/media/project-images/5992-harbour_orig.jpg', $d['images']);
        $this->assertCount(8, $d['units']);
        $this->assertSame(['type' => 'Apartment', 'floor' => 2, 'bedrooms' => 3, 'bathrooms' => 2, 'sale_status' => 'available'], $d['units'][7]);
        $this->assertSame(0, $d['units'][1]['floor']);

        // approve → project + 7 residential units (shop skipped)
        $runner = app(\App\Scraping\ScrapeRunner::class);
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $item = $runner->store($source, $run, $url, $d);
        $project = app(\App\Scraping\Applier::class)->approve($item);
        $units = \App\Models\Property::where('project_id', $project->id)->orderBy('id')->get();
        $this->assertCount(7, $units);
        $this->assertSame('Harbour — Apartment, 3-bed, 2nd floor', $units[6]->tr('title'));
        $this->assertSame(\App\Models\City::where('slug->en', 'paphos-en')->value('id'), $units[6]->city_id);
        $this->assertSame('apartments', $units[6]->type->slug['en']);
        $this->assertSame(0, $units[0]->bedrooms);   // studio
        $this->assertSame('on_sale', $project->fresh()->sale_status);
        $this->assertSame(0, $project->fresh()->bedrooms_min);

        // public: sold units hidden from listings but shown in the project's table
        $this->withoutVite();
        $this->get('/cyprus/en/properties')->assertSee('Harbour — Apartment, 3-bed, 2nd floor')->assertDontSee('Harbour — Studio, ground floor');
        $this->get("/cyprus/en/project/{$project->routeSlug()}")->assertSee('Harbour — Studio, ground floor');

        // next run: 3-bed gets sold, the 1-bed on 2nd floor disappears
        $rows[7][6] = 'Sold';
        unset($rows[6]);
        $gone = $units[5];
        $d2 = app(Extractor::class)->extract($this->harbourPage(array_values($rows)), $url, $source->extraction);
        $run2 = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $runner->store($source, $run2, $url, $d2);
        $this->assertSame('sold', $units[6]->fresh()->sale_status);
        $this->assertNull(\App\Models\Property::find($gone->id));
        $this->get("/cyprus/en/property/{$gone->id}-{$gone->slug}")->assertStatus(301);
        $this->assertCount(6, \App\Models\Property::where('project_id', $project->id)->get());

        // whole project vanishes → project and its units deleted
        app(\App\Scraping\Applier::class)->removeGone($project->fresh());
        $this->assertSame(0, \App\Models\Property::where('scraped_item_id', $item->id)->count());
    }

    public function test_kuutio_project_page(): void
    {
        $html = <<<'HTML'
<html><head><title>El Pez | Property Development in Pafos | Kuutio Homes</title>
<meta property="og:image" content="https://kuutiohomes.com/wp-content/uploads/2019/10/New-Overview-Layout-05-768x468-1.jpg"></head><body>
<header><nav><a href="/about-us/">About Us</a><a href="/projects/">Projects</a></nav><img src="/wp-content/uploads/logo.png"></header>
<h1 class="elementor-heading-title">El Pez</h1>
<a href="#">Visit website</a>
<ul class="anchors"><li><a href="#overview">Overview</a></li><li><a href="#description">Description</a></li><li><a href="#amenities">Amenities</a></li><li><a href="#location">Location</a></li></ul>
<h3>Overview</h3>
<p>Luxury beachfront villas in Yeroskipou, under 10 minutes from the airport.</p>
<ul class="elementor-icon-list-items">
 <li><span class="elementor-icon-list-text"><b>Status</b><span>Under study</span></span></li>
 <li><span class="elementor-icon-list-text"><b>Area</b><span>5,844 m²</span></span></li>
 <li><span class="elementor-icon-list-text"><b>Location</b><span>Yeroskipou Beach, Pafos</span></span></li>
 <li><span class="elementor-icon-list-text"><b>Type</b><span>Luxury Beachfront Residences</span></span></li>
 <li><span class="elementor-icon-list-text"><b>Total Villas</b><span>7</span></span></li>
</ul>
<h2>Description</h2>
<div class="elementor-text-editor"><p>El Pez consists of seven five-bedroom luxury villas spread over three levels, right on Yeroskipou beach.</p>
<p>The ground floor has an open-plan kitchen, dining and living area with sliding doors to a veranda and sea views.</p>
<p>The first floor has three en-suite bedrooms; the master bedroom has a walk-in wardrobe.</p></div>
<h2>Gallery</h2>
<div class="elementor-gallery"><a href="https://kuutiohomes.com/wp-content/uploads/2022/02/006-scaled.jpg"><img src="https://kuutiohomes.com/wp-content/uploads/2022/02/006-300x200.jpg"></a>
<a href="https://kuutiohomes.com/wp-content/uploads/2022/02/007-scaled.jpg"><img src="https://kuutiohomes.com/wp-content/uploads/2022/02/007-300x200.jpg"></a></div>
<h2>Amenities</h2>
<div class="icon-box"><i class="icon"></i><h5>VRV air conditioning system</h5></div>
<div class="icon-box"><i class="icon"></i><h5>Infinity pool</h5></div>
<div class="icon-box"><i class="icon"></i><h5>CCTV</h5></div>
<div class="icon-box"><i class="icon"></i><h5>Underfloor heating</h5></div>
<h2>Plans</h2><div><a>Master Plan</a><a>Villa A</a></div>
<h2>Location</h2>
<iframe src="https://maps.google.com/maps?q=Yeroskipou%20Municipal%20Beach&t=m&z=13&output=embed"></iframe>
<p>Yeroskipou Municipal Beach</p>
<h4>Key Transport</h4>
<ul><li><span>Coast</span><span>Beachfront</span></li><li><span>Airport</span><span>10 km</span></li><li><span>Hospital</span><span>7 km</span></li>
<li><span>Supermarket</span><span>1 km</span></li><li><span>Park</span><span>500 m</span></li><li><span>Bus Station</span><span>50 m</span></li></ul>
<h2>Enquiry</h2><form><select><option>El Pez</option><option>Elysian</option></select></form>
<footer><p>© 2025 – Kuutio Homes</p></footer>
</body></html>
HTML;
        $source = $this->source('992-kuutio-homes');
        $d = app(Extractor::class)->extract($html, 'https://kuutiohomes.com/portfolio/el-pez/', $source->extraction);

        $this->assertSame('El Pez', $d['title']);
        $this->assertSame('Under study', $d['construction_status']);
        $this->assertEquals(5844, $d['area_plot']);
        $this->assertSame('Yeroskipou Beach, Pafos', $d['city']);
        $this->assertSame(7, $d['units_total']);
        $this->assertSame('Villas', $d['type']);
        $this->assertSame(5, $d['bedrooms']);
        $this->assertStringContainsString('seven five-bedroom luxury villas', $d['description']);
        $this->assertStringContainsString('walk-in wardrobe', $d['description']);
        $this->assertStringNotContainsString('under 10 minutes', $d['description']);
        $this->assertSame(['VRV air conditioning system', 'Infinity pool', 'CCTV', 'Underfloor heating'], $d['features']);
        $this->assertContains('https://kuutiohomes.com/wp-content/uploads/2022/02/006-scaled.jpg', $d['images']);

        $nearby = \App\Scraping\Applier::nearby($d['nearby']);
        $this->assertSame(['name' => 'Airport', 'distance' => '10 km'], $nearby[0]);
        $this->assertCount(5, $nearby);

        // approve → project with all details, published page shows them
        $runner = app(\App\Scraping\ScrapeRunner::class);
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $project = app(\App\Scraping\Applier::class)->approve($runner->store($source, $run, 'https://kuutiohomes.com/portfolio/el-pez/', $d));
        $project->refresh();
        $this->assertSame('planned', $project->construction_status);
        $this->assertEquals(5844, $project->area_plot);
        $this->assertSame(7, $project->units_total);
        $this->assertSame(5, $project->bedrooms_min);
        $this->assertSame('new-build-villas', $project->type->slug['en']);
        $this->assertSame('yeroskipou', $project->city->slug['en']);
        $this->assertCount(4, $project->amenities);

        $this->withoutVite();
        $this->get("/cyprus/en/project/{$project->routeSlug()}")->assertOk()
            ->assertSee('5,844')->assertSee('Infinity pool')->assertSee('Airport')->assertSee('10 km');
    }

    private function oliasPage(array $vmOverrides = []): string
    {
        $vm = array_replace([
            'slug' => 'arbeo-park', 'name' => 'Arbeo Park',
            'tagline' => 'Elegant one- and two-bedroom luxury apartments in Anavargos.',
            'location' => 'Anavargos, Paphos, Cyprus', 'mapsUrl' => 'https://maps.google.com/?q=Anavargos%2C%20Paphos%20Cyprus',
            'type' => 'Apartment', 'status' => '12 units left', 'price' => '€285,000', 'priceNote' => 'Purchase',
            'keyFacts' => [['label' => 'Status', 'value' => '12 Units left'], ['label' => 'Grundstück', 'value' => '⚠ DATEN FEHLEN']],
            'about' => ['headline1' => '⚠ DATA MISSING — add headline.', 'text' => 'We are pleased to present Arbeo Park, a new residential development featuring luxury apartments designed with contemporary architecture and refined finishes.'],
            'units' => [['name' => 'A101', 'plots' => '⚠ DATA MISSING', 'bedrooms' => 1, 'sqm' => 54], ['name' => '⚠ DATA MISSING', 'plots' => '⚠ DATA MISSING', 'bedrooms' => 0, 'sqm' => 0]],
            'features' => ['Underfloor heating', '⚠ DATA MISSING — add features'],
            'amenities' => ['Communal pool'],
            'assets' => ['cover' => '/properties/arbeo-park/cover.jpg', 'galleryDir' => '/properties/arbeo-park/gallery/'],
        ], $vmOverrides);
        $flight = '0:["$","$L10",null,{"vm":' . json_encode($vm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '}]' . "\n";
        [$p1, $p2] = [substr($flight, 0, 120), substr($flight, 120)];            // split over two pushes, like Next.js does
        $push = fn ($chunk) => '<script>self.__next_f.push([1,' . json_encode($chunk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '])</script>';
        $img = fn ($f) => '<img alt="" src="/_next/image?url=%2Fproperties%2Farbeo-park%2Fgallery%2F' . $f . '.jpg%3Fv%3D1795662107&amp;w=1920&amp;q=75">';

        return '<html><head><title>Arbeo Park: Luxury Apartments in Anavargos | OLIAS</title><meta property="og:image" content="https://www.oliashomes.com/og/logo.png"></head><body>
<header><img src="/logo.svg" alt="Olias"></header>
<main><section class="bg-dark-bg"><h1>Arbeo Park</h1><p>Anavargos, Paphos, Cyprus</p><p>1–3 bedrooms · 28 units</p><p>Elegant one- and two-bedroom luxury apartments in Anavargos.</p></section>
<section><h2>Gallery</h2>' . $img('01') . $img('02') . $img('03') . '</section>
<section><img src="/team/charis.jpg"></section></main>
<script>self.__next_f.push([0])</script>' . $push($p1) . $push($p2) . '</body></html>';
    }

    public function test_olias_project_page(): void
    {
        $source = $this->source('745-olias-homes');
        $url = 'https://www.oliashomes.com/en/properties/arbeo-park';
        $disc = app(\App\Scraping\Discovery::class);
        $this->assertTrue($disc->matches($url, $source->discovery));
        $this->assertFalse($disc->matches('https://www.oliashomes.com/en/properties/villas', $source->discovery));
        $this->assertFalse($disc->matches('https://www.oliashomes.com/de/properties/arbeo-park', $source->discovery));

        $d = app(Extractor::class)->extract($this->oliasPage(), $url, $source->extraction);

        $this->assertSame('Arbeo Park', $d['title']);
        $this->assertSame('Anavargos, Paphos, Cyprus', $d['city']);
        $this->assertSame('Apartment', $d['type']);
        $this->assertEquals(285000, $d['price']);
        $this->assertSame('available', $d['sale_status']);
        $this->assertSame(28, $d['units_total']);
        $this->assertEquals(1, $d['bedrooms']);
        $this->assertSame(3, $d['bedrooms_max']);
        $this->assertStringContainsString('contemporary architecture', $d['description']);
        $this->assertSame(['Underfloor heating', 'Communal pool'], $d['features']);           // placeholders dropped
        $this->assertSame([
            'https://www.oliashomes.com/properties/arbeo-park/gallery/01.jpg',
            'https://www.oliashomes.com/properties/arbeo-park/gallery/02.jpg',
            'https://www.oliashomes.com/properties/arbeo-park/gallery/03.jpg',
        ], $d['images']);
        $this->assertEquals([['unit' => 'A101', 'bedrooms' => 1, 'area_covered' => 54]], $d['units']);

        // other states
        $x = fn ($o) => app(Extractor::class)->extract($this->oliasPage($o), $url, $source->extraction);
        $this->assertSame('sold', $x(['status' => 'Sold out'])['sale_status']);
        $soon = $x(['status' => 'Launch soon', 'price' => 'Ab €420,000']);
        $this->assertSame('planned', $soon['construction_status']);
        $this->assertEquals(420000, $soon['price']);
        $this->assertNull($x(['price' => 'Auf Anfrage'])['price'] ?? null);

        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $project = app(\App\Scraping\Applier::class)->approve(app(\App\Scraping\ScrapeRunner::class)->store($source, $run, $url, $d))->fresh();
        $this->assertSame('paphos-en', $project->city->slug['en']);
        $this->assertSame('apartments', $project->type->slug['en']);
        $this->assertSame(28, $project->units_total);
        $this->assertEquals(285000, $project->price_from);
    }

    private function antariaPage(): string
    {
        $spec = fn ($k, $v) => "<div class=\"section-hero-card__specification flex flex_nowrap flex_justify\"><div class=\"section-hero-card__specification-key h6 b\">$k</div><div class=\"section-hero-card__specification-value\">$v</div></div>";
        $feat = fn ($k, $v) => "<div class=\"part-card-specifications__feature flex\"><div class=\"part-card-specifications__feature-content\"><div class=\"part-card-specifications__feature-label\">$k</div><div class=\"part-card-specifications__feature-text\">$v</div></div></div>";
        $f = fn ($k, $v) => "<div class=\"item-lots__feature\"><div class=\"item-lots__feature-label color-gray-dark responsive-from-large-tablet\">$k</div><div class=\"item-lots__feature-text\">$v</div></div>";
        $lot = fn ($name, $int, $ver1, $ver2, $plot, $beds, $price, $label = '') => '<div class="section-lots__item-lots js-custom-filter-item item-lots' . ($label ? ' item-lots_disabled' : '') . '">'
            . '<div class="item-lots__preview"><picture><img src="/images/thumbs-contain-52x38-drawings/x.jpg"></picture></div>'
            . ($label ? "<div class=\"item-lots__label item-lots__label_yellow b\">$label</div>" : '')
            . "<div class=\"item-lots__caption b\">$name</div><div class=\"item-lots__features\">"
            . $f('Internal area', "$int m<sup>2</sup>") . $f('Total area', ($int + 27) . ' m<sup>2</sup>') . $f('Uncovered veranda', "$ver1 m<sup>2</sup>")
            . $f('Covered veranda', "$ver2 m<sup>2</sup>") . $f('Plot area', "$plot m<sup>2</sup>") . $f('Bedrooms', $beds) . $f('Bathrooms', $beds)
            . $f('Price per m2', $label ?: '€5 658') . '</div>'
            . "<div class=\"item-lots__price b js-custom-filter-type-price\">$price</div><a class=\"item-lots__button-primary\" href=\"#\"><span>Download PDF</span></a></div>";
        $img = fn ($h) => "<div class=\"section-hero-card__slide swiper-slide\"><picture class=\"section-hero-card__module-photo module-photo\"><source srcset=\"https://antariahomes.com/images/thumbs-contain-1880x1120-objects/$h.webp\" type=\"image/webp\"><img class=\"object-fit-cover\" src=\"https://antariahomes.com/images/thumbs-contain-1880x1120-objects/$h.jpg\" alt=\"Velaro Homes, Paphos\"></picture></div>";

        return '<html><head><title>Velaro Homes | Residential properties in Paphos | Antaria Homes</title>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Velaro Homes","brand":{"@type":"Organization","name":"Antaria Homes"},"offers":{"@type":"AggregateOffer","priceCurrency":"EUR","lowPrice":"1075000","highPrice":"1350000"}}</script></head><body>
<header><nav><a href="/en/projects/">Catalog</a></nav></header>
<section class="section"><div class="section-hero-card__wrapper wrapper"><div class="section-hero-card__header"><h1>Velaro Homes</h1><div>Cyprus, Paphos, Pegeia</div>
<div class="section-hero-card__preview"><div class="section-hero-card__slider swiper"><div class="swiper-wrapper">' . $img('Kfsbo') . $img('AvfBv') . $img('Kfsbo') . '</div></div>
<div class="section-hero-card__distance flex"><div class="section-hero-card__distance-item flex"><div class="section-hero-card__distance-text">To the sea 4 minutes</div></div><div class="section-hero-card__distance-item flex"><div class="section-hero-card__distance-text">To the school 3 minutes</div></div></div></div></div>
<div class="section-hero-card__price flex"><div class="section-hero-card__price-current h4 strong js-price-eur">from €1 075 000</div></div>
<div class="section-hero-card__specifications-list">' . $spec('Purpose', 'Sell') . $spec('City', 'Paphos') . $spec('District', 'Pegeia') . $spec('Available lots', '8 of 19') . $spec('Area', '167-207 m2') . $spec('Price per m2', 'from €5 658') . $spec('Floors', '2') . '</div>
<div class="section-hero-card__content"><div class="section-hero-card__part-card-specifications part-card-specifications"><div class="part-card-specifications__features flex">'
            . $feat('Area', '167-207 m2') . $feat('Property type', 'Residential properties') . $feat('Key handover', 'Q4 2028') . $feat('Property type', 'Villas') . $feat('Status', 'Under construction') . $feat('View', 'Sea, seashore') . '</div>
<div class="part-card-specifications__text"><p>Velaro Homes is an exclusive collection of contemporary luxury villas designed to offer a refined Mediterranean lifestyle in Pegeia.</p><p>Each villa has a private pool.</p></div></div></div>
<div class="section-hero-card__features"><div class="section-hero-card__features-list flex"><div class="section-hero-card__features-item h6">swimming pool</div><div class="section-hero-card__features-item h6">underfloor heating</div></div></div>
<a href="https://www.google.com/maps/place/34.8856,32.3592" target="_blank">View on map</a></div></section>
<section class="section-lots"><div class="section-lots__wrapper"><div class="section-lots__header"><h2 class="section-lots__title">Available lots</h2></div>
<div class="section-lots__list-labels"><div>Floor plan</div><div>Lots</div><div>Internal area</div><div>Bedrooms</div><div class="section-lots__list-label section-lots__list-label_price">Price</div></div>'
            . $lot('Villa 17', 190, 15, 27, 385, 3, '€1 075 000') . $lot('Villa 8', 207, 19, 27, 540, 4, '€1 350 000')
            . $lot('Villa 1', 207, 19, 27, 517, 4, 'Reserved', 'Reserved') . $lot('Villa 11', 206, 10, 27, 547, 4, 'Sold') . '</div></section>
<footer>© Antaria Homes</footer></body></html>';
    }

    public function test_antaria_agency_project_page(): void
    {
        $source = $this->source('antaria-homes');
        $this->assertTrue(app(\App\Scraping\Discovery::class)->matches('https://antariahomes.com/en/project/velarohomes/', $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://antariahomes.com/project/velarohomes/', $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://antariahomes.com/projects/paphos/', $source->discovery));
        $this->assertFalse(app(\App\Scraping\Discovery::class)->matches('https://antariahomes.com/articles/x/', $source->discovery));

        $url = 'https://antariahomes.com/en/project/velarohomes/';
        $d = app(Extractor::class)->extract($this->antariaPage(), $url, $source->extraction);

        $this->assertSame('Velaro Homes', $d['title']);
        $this->assertNotSame('sold', $d['sale_status'] ?? null);        // 8 of 19 available
        $this->assertSame('sold', app(Extractor::class)->extract(str_replace('>8 of 19<', '>0 of 19<', $this->antariaPage()), $url, $source->extraction)['sale_status']);
        $this->assertSame('Pegeia', $d['city']);
        $this->assertSame('Paphos, Pegeia', $d['address']);
        $this->assertEquals(1075000, $d['price']);
        $this->assertSame(19, $d['units_total']);
        $this->assertSame('2028-12-31', substr((string) $d['completion_date'], 0, 10));
        $this->assertSame('Under construction', $d['construction_status']);
        $this->assertSame('Residential properties, Villas', $d['type']);
        $this->assertSame(['swimming pool', 'underfloor heating'], $d['features']);
        $this->assertSame(['To the sea 4 minutes', 'To the school 3 minutes'], $d['nearby']);
        $this->assertStringContainsString('refined Mediterranean lifestyle', $d['description']);
        $this->assertSame([
            'https://antariahomes.com/images/thumbs-contain-1880x1120-objects/Kfsbo.jpg',
            'https://antariahomes.com/images/thumbs-contain-1880x1120-objects/AvfBv.jpg',
        ], $d['images']);
        $this->assertEqualsWithDelta(34.8856, $d['lat'], 0.0001);
        $this->assertEqualsWithDelta(32.3592, $d['lng'], 0.0001);

        $this->assertCount(4, $d['units']);
        $this->assertEquals(['unit' => 'Villa 17', 'area_covered' => 190, 'area_veranda' => 42, 'area_plot' => 385, 'bedrooms' => 3, 'bathrooms' => 3, 'price' => 1075000, 'sale_status' => 'available'], $d['units'][0]);
        $this->assertSame('reserved', $d['units'][2]['sale_status']);
        $this->assertArrayNotHasKey('price', $d['units'][2]);
        $this->assertSame('sold', $d['units'][3]['sale_status']);

        $runner = app(\App\Scraping\ScrapeRunner::class);
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $item = $runner->store($source, $run, $url, $d);
        $this->assertSame('pending', $item->state);
        $project = app(\App\Scraping\Applier::class)->approve($item)->fresh();
        $this->assertSame('peyia', $project->city->slug['en']);              // district Pegeia beats city Paphos
        $this->assertSame('new-build-villas', $project->type->slug['en']);
        $this->assertSame(4, $project->properties()->count());               // every lot is a unit; sold ones are hidden from the catalog
        $this->assertSame('sold', $project->properties()->where('unit_key', 'like', '%11%')->value('sale_status'));
        $this->assertEquals(1075000, $project->price_from);
    }

    public function test_antaria_skips_projects_already_listed_by_their_developer(): void
    {
        $olias = \App\Models\Developer::where('slug', '745-olias-homes')->first();
        $existing = \App\Models\Project::create(['country_id' => $olias->country_id, 'developer_id' => $olias->id, 'name' => ['en' => 'Velaro'], 'slug' => 'velaro']);

        $source = $this->source('antaria-homes');
        $d = app(Extractor::class)->extract($this->antariaPage(), 'https://antariahomes.com/en/project/velarohomes/', $source->extraction);
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $item = app(\App\Scraping\ScrapeRunner::class)->store($source, $run, 'https://antariahomes.com/en/project/velarohomes/', $d);

        $this->assertSame('rejected', $item->state);
        $this->assertStringContainsString("project #{$existing->id}", $item->last_error);
        $this->assertStringContainsString('Olias Homes', $item->last_error);
        // the note survives the next run
        $run2 = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $this->assertStringContainsString('Already in the catalog', app(\App\Scraping\ScrapeRunner::class)->store($source, $run2, 'https://antariahomes.com/en/project/velarohomes/', $d)->last_error);

        $this->assertSame('velaro', \App\Scraping\ScrapeRunner::projectKey('The Velaro Homes'));
        $this->assertSame('pafiliaplaza', \App\Scraping\ScrapeRunner::projectKey('Pafilia Plaza Residences'));
    }

    public function test_discovery_rewrite(): void
    {
        $cfg = ['type' => 'urls', 'urls' => ['https://antariahomes.com/project/rays/', 'https://antariahomes.com/project/rays/'],
            'rewrite' => ['#^(https?://antariahomes\.com)/project/#' => '$1/en/project/']];
        $this->assertSame(['https://antariahomes.com/en/project/rays/'], app(\App\Scraping\Discovery::class)->discover($cfg, 'https://antariahomes.com')['urls']);
    }

    private function africanosPage(): string
    {
        $rows = [['304', 'AVAILABLE', '2', '3', '82', '18', '–', '70', 'YES'], ['303', 'SOLD', '1', '2', '53', '18', '68', '', 'YES'],
            ['302', '€245,000', '1', '1', '54', '16', '', '', 'YES'], ['201', 'RESERVED', '2', '2', '83', '22', '', '', 'YES']];
        $tr = fn ($r) => '<tr>' . implode('', array_map(fn ($c) => "<td>$c</td>", $r)) . '</tr>';
        $img = fn ($f) => "<div class=\"swiper-slide\"><img decoding=\"async\" src=\"https://africanosproperties.com/wp-content/uploads/2025/03/{$f}-1024x683.jpg\"></div>";

        return '<html><head><title>Amber Residences - Africanos Properties</title></head><body>
<header><nav><a href="/projects/">Projects</a></nav></header>
<main><h1>AMBER RESIDENCES – Under Construction – Completion year 2027</h1>
<h2>Project Details</h2>
<p>Amber Residences is a new residential project under development by Africanos Property Developers, located in the prestigious Agios Nikolaos area of Larnaca. Just 3 km from Finikoudes Beach.</p>
<p>The project will feature 12 spacious apartments across three floors, including one- and two-bedroom units, all designed with functional layouts and premium finishes.</p>
<p><a href="/brochure.pdf">DOWNLOAD BROCHURE</a></p>
<h3>Project Gallery</h3>
<div class="swiper gallery-swiper"><div class="swiper-wrapper">' . $img('pt2302_ext_0007') . $img('pt2302_ext_0006') . '</div></div>
<h3>Architectural Plans</h3><div class="swiper plans-swiper"><div class="swiper-wrapper">' . $img('plan_first_floor') . '</div></div>
<figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr><th>Apartment No.</th><th>Price (€)</th><th>Bedrooms</th><th>Bathrooms</th><th>Internal Covered Area (m2)</th><th>Covered Balconies (m2)</th><th>Uncovered Balconies (m2)</th><th>Roof Garden (m2)</th><th>Parking</th></tr></thead><tbody>'
            . implode('', array_map($tr, $rows)) . '</tbody></table></figure>
<h3>Project Location</h3><iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3262.1!2d33.6201!3d34.9089!2m3!1f0!2f0!3f0"></iframe>
<h3>Additional Info</h3><p>First time buyers who purchase a property for permanent residence are entitled to a lower VAT rate of 5% subject to approval of the Cyprus VAT office.</p>
</main><footer>Africanos Properties</footer></body></html>';
    }

    public function test_africanos_project_page(): void
    {
        $source = $this->source('africanos-properties');
        $disc = app(\App\Scraping\Discovery::class);
        $this->assertTrue($disc->matches('https://africanosproperties.com/project/amber-residences-under-study-completion-december-2027/', $source->discovery));
        $this->assertFalse($disc->matches('https://africanosproperties.com/project/land-near-golden-bay-beach/', $source->discovery));
        $this->assertFalse($disc->matches('https://africanosproperties.com/project/livadia-commercial-shops/', $source->discovery));
        $this->assertFalse($disc->matches('https://africanosproperties.com/projects/', $source->discovery));

        // discovery reads the /projects/ page (not the home page)
        config(['scraper.delay_ms' => 0]);
        \Illuminate\Support\Facades\Http::fake([
            'africanosproperties.com/robots.txt' => \Illuminate\Support\Facades\Http::response("User-agent: *\nDisallow:\n"),
            'africanosproperties.com/projects/' => \Illuminate\Support\Facades\Http::response('<html><body><a href="https://africanosproperties.com/project/amber-residences-under-study-completion-december-2027/">Amber</a> <a href="/project/ruby-residences/">Ruby</a> <a href="/project/land-near-golden-bay-beach/">Land</a> <a href="/projects/">All</a></body></html>'),
            '*' => \Illuminate\Support\Facades\Http::response('<html><body>home</body></html>'),
        ]);
        $found = $disc->discover($source->discovery, $source->base_url)['urls'];
        $this->assertSame(['https://africanosproperties.com/project/amber-residences-under-study-completion-december-2027/', 'https://africanosproperties.com/project/ruby-residences/'], array_values($found));

        $url = 'https://africanosproperties.com/project/amber-residences-under-study-completion-december-2027/';
        $d = app(Extractor::class)->extract($this->africanosPage(), $url, $source->extraction);

        $this->assertSame('Amber Residences', $d['title']);
        $this->assertNotSame('sold', $d['sale_status'] ?? null);
        $sold = app(Extractor::class)->extract(str_replace('<h1>AMBER RESIDENCES – Under Construction', '<h1>SOLD OUT – Marina Home Residences – Under Construction', $this->africanosPage()), $url, $source->extraction);
        $this->assertSame('Marina Home Residences', $sold['title']);
        $this->assertSame('sold', $sold['sale_status']);
        $this->assertSame('Under Construction', $d['construction_status']);
        $this->assertStringStartsWith('2027', (string) $d['completion_date']);
        $this->assertSame('Larnaca', $d['city']);
        $this->assertStringContainsString('Agios Nikolaos area of Larnaca', $d['description']);
        $this->assertStringContainsString('12 spacious apartments', $d['description']);
        $this->assertStringNotContainsString('VAT', $d['description']);
        $this->assertSame([
            'https://africanosproperties.com/wp-content/uploads/2025/03/pt2302_ext_0007.jpg',
            'https://africanosproperties.com/wp-content/uploads/2025/03/pt2302_ext_0006.jpg',
        ], $d['images']);                                                             // full size, no floor plans
        $this->assertEqualsWithDelta(34.9089, $d['lat'], 0.0001);

        $this->assertCount(4, $d['units']);
        $u = collect($d['units'])->keyBy('unit');
        $this->assertSame('available', $u['304']['sale_status']);
        $this->assertSame(2, $u['304']['bedrooms']);
        $this->assertEquals(82, $u['304']['area_covered']);
        $this->assertEquals(18, $u['304']['area_veranda']);
        $this->assertSame('sold', $u['303']['sale_status']);
        $this->assertSame('reserved', $u['201']['sale_status']);
        $this->assertEquals(245000, $u['302']['price']);

        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $project = app(\App\Scraping\Applier::class)->approve(app(\App\Scraping\ScrapeRunner::class)->store($source, $run, $url, $d))->fresh();
        $this->assertSame('larnaca', $project->city->slug['en']);
        $this->assertSame('africanos-properties', $project->developer->slug);
        $this->assertSame('in_progress', $project->construction_status);
        $this->assertEquals(245000, $project->price_from);
        $this->assertSame(4, $project->properties()->count());
    }
}
