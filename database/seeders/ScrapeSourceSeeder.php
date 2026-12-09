<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Developer;
use App\Models\ScrapeSource;
use Illuminate\Database\Seeder;

/**
 * Scrape sources for the developers on learnician.com.
 *
 * Presets were written from each site's public sitemap / listing pages and the field labels shown on
 * their property pages (Nov 2026). Labels are matched case-insensitively ("Bedrooms: 3", <dt>Bedrooms</dt><dd>3</dd>…).
 * Sources are created INACTIVE — press "Test" in Admin → Sources, then enable.
 * Re-running this seeder updates discovery/extraction of preset sources (your "Active" flag is kept).
 *
 * entity "property" = one page per unit (apartment 302, villa 5);
 * entity "project"  = one page per development (the site has no per-unit pages). If the project page
 *                    has a units/availability table ("units" rule), every row becomes a Property linked to it.
 */
class ScrapeSourceSeeder extends Seeder
{
    public function run(): void
    {
        $cy = Country::where('code', 'cyprus')->firstOrFail();

        foreach ($this->presets() as $slug => $p) {
            $dev = Developer::where('slug', $slug)->first();
            if (! $dev) {
                continue;
            }
            $dev->update(['website' => $p['website']]);
            if (! empty($p['default_city'])) {
                $p['defaults']['city_id'] = \App\Models\City::where('slug->en', $p['default_city'])->value('id');
            }

            $source = ScrapeSource::where('developer_id', $dev->id)->orderBy('id')->first()
                ?? new ScrapeSource(['developer_id' => $dev->id, 'is_active' => false]);

            $source->fill([
                'country_id' => $cy->id,
                'name' => $dev->name,
                'base_url' => $p['website'],
                'entity' => $p['entity'],
                'discovery' => $p['discovery'],
                'extraction' => $p['extraction'] ?? [],
                'defaults' => array_merge(['locale' => 'en'], $source->defaults ?? [], $p['defaults'] ?? []),
                'notes' => $p['notes'] ?? null,
            ])->save();
        }
    }

    /** Shared rule snippets */
    private const SOLD_MAP = ['sold out' => 'sold', 'sold' => 'sold', 'reserv' => 'reserved', 'resale' => 'available', 'for sale' => 'available', 'available' => 'available', 'on sale' => 'available'];

    private function presets(): array
    {
        $status = fn (array $labels) => ['label' => $labels, 'map' => self::SOLD_MAP, 'default' => 'available'];
        // Africanos: paragraphs between the "Project Details" and "Project Location"/"Additional Info" headings
        $afHead = '*[self::h1 or self::h2 or self::h3 or self::h4]';
        $afPath = "//p[string-length(normalize-space()) > 80][preceding::{$afHead}[normalize-space()='Project Details']][following::{$afHead}[normalize-space()='Additional Info' or normalize-space()='Project Location']]";
        $afDesc = 'xpath:' . $afPath;
        // value of a <dt> in a fact list (case-insensitive): <dt>Price Range</dt><dd>€180k - €400k</dd>
        $dlFact = fn (array $labels) => "xpath://dl[contains(@class,'studio-facts')]//dt[" . implode(' or ', array_map(
            fn ($l) => "translate(normalize-space(),'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='{$l}'", $labels)) . ']/following-sibling::dd[1]';

        return [
            // ───── Unit-level sites ─────
            '477-property-gallery' => [
                'website' => 'https://cypruspropertygallery.com',
                'entity' => 'property',
                'notes' => 'No sitemap.xml — crawls the two listing pages. Unit URLs: /sale-en/zhilaya-nedvizhimost-en/appartamenti-en/{slug}',
                'discovery' => [
                    'type' => 'listing',
                    'start_urls' => [
                        'https://cypruspropertygallery.com/sale-en/zhilaya-nedvizhimost-en/appartamenti-en',
                        'https://cypruspropertygallery.com/sale-en/zhilaya-nedvizhimost-en/doma-villi-en',
                    ],
                    'link_selector' => 'a',
                    'include' => '#/sale-en/zhilaya-nedvizhimost-en/(appartamenti-en|doma-villi-en)/[^/?\#]+/?$#',
                    'exclude' => '#/page-\d+/?$#',
                    'next_selector' => '.pagination a, a[rel=next], .page-numbers a, .pager a',
                    'max_pages' => 40,
                ],
            ],

            'aristo' => [
                'website' => 'https://www.aristodevelopers.com',
                'entity' => 'property',
                'notes' => 'Units: /properties/{slug} (500+ in sitemap, most sold — sold ones are auto-skipped). /property/{slug} are project pages.',
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://www.aristodevelopers.com/sitemap.xml',
                    'include' => '#/properties/[^/?\#]+/?$#', 'exclude' => '#temp-name#', 'limit' => 3000,
                ],
                'extraction' => [
                    'title' => 'h1',
                    'project' => ['selector' => 'h1', 'regex' => '^(.+?)\s+[-–]\s+'],
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedrooms']],
                    'bathrooms' => ['label' => ['Bathrooms'], 'strict' => true],
                    'area_covered' => ['label' => ['Total covered area'], 'strict' => true],
                    'area_veranda' => ['label' => ['Covered verandas'], 'strict' => true],
                    'area_plot' => ['label' => ['Plot size'], 'strict' => true],
                    'floor' => ['strict' => true],
                    'city' => ['label' => ['Area']],
                    'type' => ['label' => ['Type']],
                    'sale_status' => $status(['Status']),
                    'construction_status' => ['label' => ['Construction Stage']],
                ],
            ],

            '443-pafilia' => [
                'website' => 'https://www.pafilia.com',
                'entity' => 'property',
                'notes' => 'Units: /properties/all/{city}/{project}/{unit}/ from property-sitemap.xml. Athens (Greece) excluded.',
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://www.pafilia.com/property-sitemap.xml',
                    'include' => '#/properties/all/[^/]+/[^/]+/[^/]+/?$#', 'exclude' => '#/all/(athens|greece)/#',
                ],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedrooms']],
                    'bathrooms' => ['label' => ['Bathrooms']],
                    'area_covered' => ['label' => ['Property Size', 'Covered Area', 'Internal Area'], 'strict' => true],
                    'sale_status' => $status(['Property Status', 'Status']),
                    'project' => ['from' => 'url', 'regex' => '/all/[^/]+/([^/]+)/', 'type' => 'title'],
                    'city' => ['from' => 'url', 'regex' => '/all/([^/]+)/', 'type' => 'title'],
                    'floor' => ['selector' => 'h1', 'regex' => '(\d+)(?:st|nd|rd|th)\s+floor', 'strict' => true],
                ],
            ],

            '648-leptos-estate' => [
                'website' => 'https://www.leptosestates.com',
                'entity' => 'property',
                'notes' => 'Sitemap index with property-sitemap1..10. English unit pages only (no /de/ /ru/ /zh-hans/). Plots excluded.',
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://www.leptosestates.com/sitemap.xml',
                    'include' => '#leptosestates\.com/properties/[^/]+/?$#', 'exclude' => '#plot#', 'limit' => 3000,
                ],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedroom']],
                    'bathrooms' => ['label' => ['Bathroom']],
                    'area_covered' => ['label' => ['Total Covered Area', 'Covered Area'], 'strict' => true],
                    'city' => ['label' => ['Location']],
                    'type' => ['label' => ['Type']],
                    'project' => ['label' => ['Project']],
                    'sale_status' => $status(['Status']),
                    'floor' => ['strict' => true],
                ],
            ],

            'inex' => [
                'website' => 'https://inex-group.com',
                'entity' => 'property',
                'notes' => 'Units: /units/{project}-{type}-{n}. Webflow site; images on cdn.prod.website-files.com.',
                'discovery' => ['type' => 'sitemap', 'url' => 'https://inex-group.com/sitemap.xml', 'include' => '#/units/[^/]+/?$#'],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedrooms']],
                    'bathrooms' => ['label' => ['Bathrooms']],
                    'area_covered' => ['label' => ['Total covered area', 'Internal area'], 'strict' => true],
                    'area_veranda' => ['label' => ['Covered areas'], 'strict' => true],
                    'area_plot' => ['label' => ['Plot area'], 'strict' => true],
                    'city' => ['label' => ['Location']],
                    'type' => ['label' => ['Type']],
                    'sale_status' => $status(['Status']),
                    'project' => ['from' => 'url', 'regex' => '/units/(.+?)-(?:villa|apartment|townhouse|penthouse|maisonette|house|flat|studio|bungalow|duplex)', 'type' => 'title'],
                    'floor' => ['strict' => true],
                ],
            ],

            '602-aristodemou-developers' => [
                'website' => 'https://aristodemou-developers.com',
                'entity' => 'property',
                'notes' => 'Agency-style site (also resales and rentals). Rentals excluded by URL. Gallery is loaded by JS — usually only the main photo (og:image).',
                'discovery' => [
                    'type' => 'listing', 'start_urls' => ['https://aristodemou-developers.com/properties-for-sale/'],
                    'link_selector' => 'a', 'include' => '#/property-\d+/#', 'exclude' => '#rent#i',
                    'next_selector' => '.pagination a, a.next, a[rel=next], .page-numbers a', 'max_pages' => 30,
                ],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedrooms']],
                    'bathrooms' => ['label' => ['Bathrooms']],
                    'area_covered' => ['label' => ['Covered area', 'Covered'], 'strict' => true],
                    'area_plot' => ['label' => ['Plot'], 'strict' => true],
                    'floor' => ['label' => ['Floor'], 'strict' => true],
                    'city' => ['label' => ['Location']],
                    'sale_status' => $status(['Status']),
                ],
            ],

            // ───── Project-level sites (no per-unit pages) ─────
            '745-olias-homes' => [
                'default_city' => 'paphos-en',
                'website' => 'https://www.oliashomes.com',
                'entity' => 'project',
                'notes' => 'Next.js site: every project page embeds its data as JSON ("vm" object in the self.__next_f flight data) — read with "rsc" rules. Fields not filled in their CMS hold placeholders ("⚠ DATA MISSING") which are ignored. Hero line "1–3 bedrooms · 28 units"; photos via /_next/image (unwrapped to /properties/{slug}/gallery/NN.jpg). Prices "Ab €475,000" (= from), "Auf Anfrage" (= on request).',
                'discovery' => ['type' => 'sitemap', 'url' => 'https://www.oliashomes.com/sitemap.xml',
                    'include' => '#/en/properties/[^/?\#]+/?$#', 'exclude' => '#/en/properties/(villas|apartments|penthouses|commercial|all)/?$#'],
                'extraction' => [
                    'title' => ['rsc' => 'vm.name', 'strict' => true],
                    'city' => ['rsc' => 'vm.location', 'strict' => true],            // "Anavargos, Paphos, Cyprus"
                    'address' => ['rsc' => 'vm.location', 'strict' => true],
                    'type' => ['rsc' => 'vm.type', 'strict' => true],                // Villa / Apartment / Penthouse
                    'price' => ['rsc' => 'vm.price', 'type' => 'price', 'strict' => true],
                    // "12 units left" / "Available" / "Launch soon" / "Sold out"
                    'sale_status' => ['rsc' => 'vm.status', 'map' => ['sold' => 'sold'], 'default' => 'available'],
                    'construction_status' => ['rsc' => 'vm.status', 'map' => ['launch soon' => 'planned', 'coming soon' => 'planned'], 'strict' => true],
                    'units_total' => ['selector' => "xpath://*[text()[contains(., ' units')]]", 'regex' => '(\d+)\s+units', 'type' => 'int', 'strict' => true],
                    'bedrooms' => ['selector' => "xpath://*[text()[contains(., 'bedroom')]]", 'regex' => '(\d+)(?:\s*[–—-]\s*\d+)?\s+bedrooms?', 'strict' => true],
                    'bedrooms_max' => ['selector' => "xpath://*[text()[contains(., 'bedroom')]]", 'regex' => '\d+\s*[–—-]\s*(\d+)\s+bedrooms', 'type' => 'int', 'strict' => true],
                    'description' => ['rsc' => 'vm.about.text', 'type' => 'html', 'strict' => true],
                    'features' => ['rsc' => ['vm.features', 'vm.amenities'], 'multiple' => true, 'strict' => true],
                    'images' => ['selector' => 'img[src*="%2Fproperties%2F"], img[src^="/properties/"]', 'attr' => 'src', 'multiple' => true, 'strict' => true],
                    'units' => ['rsc' => 'vm.units', 'fields' => ['unit' => 'name', 'bedrooms' => 'bedrooms', 'area_covered' => 'sqm', 'area_plot' => 'plots', 'price' => 'price', 'sale_status' => 'status']],
                ],
            ],
            'antaria-homes' => [
                'website' => 'https://antariahomes.com',
                'entity' => 'project',
                'notes' => 'Agency site (Laravel). The sitemap lists ~700 projects in Russian (/project/{slug}/) and English (/en/project/{slug}/); the English ones are scraped. Hero specs are key/value rows (City, District, Available lots "8 of 19"), feature cards (Key handover, Status, Property type), lots are cards (.item-lots) with label/value features; "Reserved"/"Sold" replace the price. Projects already in the catalog under their real developer are auto-rejected (defaults.skip_known_projects).',
                'defaults' => ['skip_known_projects' => true],
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://antariahomes.com/sitemap.xml',
                    // the sitemap lists every project twice: /project/{slug}/ (Russian) and /en/project/{slug}/ — we take English
                    'include' => '#^https?://(www\.)?antariahomes\.com/en/project/[^/]+/?$#',
                    'limit' => 1000,                                     // ~700 projects
                ],
                'extraction' => [
                    'title' => 'h1',
                    // District ("Pegeia", "Germasogeia") first, then City for the address/fallback
                    'city' => ['selector' => "xpath://div[contains(@class,'section-hero-card__specification-key')][normalize-space()='District']/following-sibling::div[1]", 'strict' => true],
                    'address' => [
                        'selector' => "xpath://div[contains(@class,'section-hero-card__specification-key')][normalize-space()='City' or normalize-space()='District']/following-sibling::div[1]",
                        'multiple' => true, 'join' => ', ', 'strict' => true,
                    ],
                    'price' => ['selector' => '.section-hero-card__price-current', 'type' => 'price', 'strict' => true],
                    'units_total' => [
                        'selector' => "xpath://div[contains(@class,'section-hero-card__specification-key')][normalize-space()='Available lots']/following-sibling::div[1]",
                        'regex' => '(?:of|из)\s*(\d+)', 'type' => 'int', 'strict' => true,
                    ],
                    'completion_date' => ['selector' => "xpath://div[contains(@class,'part-card-specifications__feature-label')][normalize-space()='Key handover']/following-sibling::*[1]", 'type' => 'date', 'strict' => true],
                    'construction_status' => ['selector' => "xpath://div[contains(@class,'part-card-specifications__feature-label')][normalize-space()='Status']/following-sibling::*[1]", 'strict' => true],
                    // two "Property type" cards: "Residential properties" and "Villas"
                    'type' => [
                        'selector' => "xpath://div[contains(@class,'part-card-specifications__feature-label')][normalize-space()='Property type']/following-sibling::*[1]",
                        'multiple' => true, 'join' => ', ', 'strict' => true,
                    ],
                    'features' => ['selector' => '.section-hero-card__features-item', 'multiple' => true, 'strict' => true],
                    'nearby' => ['selector' => '.section-hero-card__distance-item', 'multiple' => true, 'strict' => true],
                    'description' => ['selector' => '.part-card-specifications__text', 'type' => 'html', 'strict' => true],
                    'images' => ['selector' => '.section-hero-card__slide img', 'attr' => 'src|data-src', 'multiple' => true, 'strict' => true],
                    'units' => [
                        'cards' => '.item-lots', 'name' => '.item-lots__caption',
                        'feature' => '.item-lots__feature', 'label' => '.item-lots__feature-label', 'value' => '.item-lots__feature-text',
                        'price' => '.item-lots__price', 'status' => '.item-lots__label',
                    ],
                    // "0 of 19" available lots → sold out (skipped as new, marked sold if it was published)
                    'sale_status' => [
                        'selector' => "xpath://div[contains(@class,'section-hero-card__specification-key')][normalize-space()='Available lots']/following-sibling::div[1]",
                        'regex' => '^\s*(0)\s*(?:of|из)', 'map' => ['0' => 'sold'], 'strict' => true,
                    ],
                ],
            ],

            // Larnaca developer (WordPress). /projects/ lists the current projects (the sitemap also has old plots/land).
            'africanos-properties' => [
                'default_city' => 'larnaca',
                'website' => 'https://africanosproperties.com',
                'entity' => 'project',
                'notes' => 'Current projects from the /projects/ page. The h1 holds name + stage + completion ("AMBER RESIDENCES  Under Construction  Completion year 2027"). Units: a plain <table> (Apartment No. | Price (€) | Bedrooms | …) where the price column says AVAILABLE/SOLD or a price. Gallery: .gallery-swiper (floor plans in .plans-swiper are skipped). Map: Google Maps embed.',
                'discovery' => [
                    'type' => 'listing', 'start_urls' => ['https://africanosproperties.com/projects/'],
                    'link_selector' => 'a[href*="/project/"]',
                    'include' => '#africanosproperties\.com/project/[^/]+/?$#',
                    'exclude' => '#/project/(land|plot|commercial|livadia-commercial|.*-shops?)\b#',
                ],
                'extraction' => [
                    // "SOLD OUT – Marina Home Residences – Under Construction – Completion year 2027"
                    'title' => ['selector' => 'h1', 'regex' => '(?i)^(?:sold\s*out\s*[–—-]\s*)?(.+?)(?:\s+[–—-]\s|\s+(?:under|completed|coming|ready|pre-?construction)\b|$)', 'type' => 'title'],
                    'construction_status' => ['selector' => 'h1', 'regex' => '(?i)(under\s+construction|under\s+study|pre-?construction|completed|coming\s+soon|ready)', 'strict' => true],
                    'completion_date' => ['selector' => 'h1', 'regex' => '(?i)completion(?:\s+year)?\s+(.*\d{4})', 'type' => 'date', 'strict' => true],
                    'sale_status' => ['selector' => 'h1', 'regex' => '(?i)(sold\s*out)', 'map' => ['sold' => 'sold'], 'strict' => true],
                    // the description names the area: "…located in the Agios Nikolaos area of Larnaca" (villages like Kiti → default Larnaca)
                    'city' => ['selector' => 'xpath:(' . $afPath . ')[1]', 'regex' => '\b(Larnaca|Larnaka|Nicosia|Limassol|Paphos|Ayia Napa|Protaras|Paralimni)\b', 'strict' => true],
                    'description' => ['selector' => $afDesc, 'type' => 'html', 'join' => true, 'strict' => true],
                    'images' => ['selector' => '.gallery-swiper img', 'attr' => 'src|data-src', 'multiple' => true, 'strict' => true],
                    'units' => ['table' => 'auto'],
                    'price' => ['strict' => true],                     // from the units (most tables show only AVAILABLE/SOLD)
                ],
            ],

            '760-domenica-group' => [
                'default_city' => 'paphos-en',
                'website' => 'https://www.domenicagroup.com',
                'entity' => 'project',
                'notes' => 'English portfolio pages (/portfolio/{slug}; other languages are /il/, /ru/… prefixes). Facts are <dl class="studio-facts"> dt/dd pairs in the side card ("Villas 12", "Price Range €1,200mil - €1,250mil"), distances in dl.studio-nearby-list, units are article.studio-unit-card (no unit prices, status per unit), gallery in the JSON-LD Place.',
                'discovery' => ['type' => 'sitemap', 'url' => 'https://www.domenicagroup.com/sitemap.xml', 'include' => '#domenicagroup\.com/portfolio/[^/]+/?$#'],
                'extraction' => [
                    'title' => 'h1',
                    'city' => ['selector' => $dlFact(['location']), 'strict' => true],
                    'address' => ['selector' => $dlFact(['location']), 'strict' => true],
                    'type' => ['selector' => $dlFact(['type']), 'strict' => true],
                    'price' => ['selector' => $dlFact(['price range', 'home price range', 'villa price range', 'price']), 'type' => 'price', 'strict' => true],
                    'units_total' => ['selector' => $dlFact(['homes', 'villas', 'apartments', 'townhouses', 'maisonettes', 'residences', 'units', 'houses']), 'type' => 'int', 'strict' => true],
                    'construction_status' => ['selector' => $dlFact(['construction stage']), 'strict' => true],
                    'sale_status' => ['selector' => $dlFact(['status']), 'map' => self::SOLD_MAP, 'default' => 'available'],
                    'description' => ['selector' => "xpath://section[@id='projects']//p[string-length(normalize-space()) > 60]", 'type' => 'html', 'join' => true, 'strict' => true],
                    // distance list: name, value, name, value …
                    'nearby' => ['selector' => "xpath://dl[contains(@class,'studio-nearby-list')]//*[self::dt or self::dd]", 'multiple' => true, 'strict' => true],
                    'units' => [
                        'cards' => 'article.studio-unit-card', 'name' => 'h3', 'status' => '.studio-unit-status',
                        'feature' => 'dl.studio-unit-facts > div', 'label' => 'dt', 'value' => 'dd',
                        'generic' => ['Unit specification'],
                        'columns' => [
                            'area_veranda' => ['veranda', 'terrace', 'balcon', 'unc. area', 'uncovered'],
                            'area_covered' => ['internal covered', 'covered', 'cov. area', 'cov area', 'internal', 'total area', 'area'],
                        ],
                    ],
                    // images: the JSON-LD Place gallery is picked up automatically
                ],
            ],

            '963-korantina-homes' => [
                'website' => 'https://korantinahomes.com',
                'entity' => 'project',
                'notes' => 'Project pages carry description and photos only (no structured specs).',
                'discovery' => ['type' => 'sitemap', 'url' => 'https://korantinahomes.com/sitemap.xml', 'include' => '#/projects/[^/]+/?$#'],
                'extraction' => ['title' => 'h1'],
                'default_city' => 'paphos-en',
            ],

            '332-medousa' => [
                'default_city' => 'paphos-en',
                'website' => 'https://medousadevelopers.com',
                'entity' => 'project',
                'discovery' => ['type' => 'sitemap', 'url' => 'https://medousadevelopers.com/sitemap.xml', 'include' => '#/en/project/[^/]+/?$#'],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Prices from', 'Price'], 'strict' => true],
                    'city' => ['label' => ['Location']],
                    'type' => ['label' => ['Type']],
                    'sale_status' => $status(['Status']),
                    'completion_date' => ['label' => ['Expected Delivery', 'Delivery']],
                ],
            ],

            '608-island-blue' => [
                'default_city' => 'paphos-en',
                'website' => 'https://www.islandbluecyprus.com',
                'entity' => 'project',
                'notes' => 'No sitemap — crawls "current projects" listing (2 pages).',
                'discovery' => [
                    'type' => 'listing', 'start_urls' => ['https://www.islandbluecyprus.com/projects/search:category-current-projects'],
                    'link_selector' => 'a', 'include' => '#islandbluecyprus\.com/projects/(?!search)[^/?:]+/?$#',
                    'next_selector' => 'a[href*="?page="]', 'max_pages' => 10,
                ],
                'extraction' => [
                    'title' => 'h1',
                    // <title>Harbour - Paphos - Kato Paphos - Island Blue Cyprus</title>
                    'city' => ['selector' => 'title', 'regex' => '^.+?\s-\s(.+?)\s-\sIsland Blue'],
                    'address' => ['selector' => 'title', 'regex' => '^.+?\s-\s(.+?)\s-\sIsland Blue'],
                    // "Project Units" table: Type | Floor | Bedrooms | Bathrooms | Pool | Parking | Availability
                    'units' => ['table' => 'auto'],
                ],
            ],

            '992-kuutio-homes' => [
                'default_city' => 'paphos-en',
                'website' => 'https://kuutiohomes.com',
                'entity' => 'project',
                'notes' => 'WordPress/Elementor. Page sections are H2 headings: Description, Gallery, Amenities, Plans, Location, Enquiry — rules read the content between them. Overview facts are "Status / Area / Location / Type / Total Villas".',
                'discovery' => [
                    'type' => 'listing', 'start_urls' => ['https://kuutiohomes.com/projects/', 'https://kuutiohomes.com/'],
                    'link_selector' => 'a', 'include' => '#/portfolio/[^/]+/?$#', 'max_pages' => 5,
                ],
                'extraction' => [
                    'title' => 'h1',
                    'construction_status' => ['label' => ['Status'], 'strict' => true],
                    'area_plot' => ['label' => ['Area'], 'strict' => true],
                    'city' => ['label' => ['Location']],
                    'address' => ['label' => ['Address', 'Location']],
                    'units_total' => ['label' => ['Total Villas', 'Total Apartments', 'Total Houses', 'Total Units', 'Total Residences'], 'strict' => true],
                    // "Total Villas" → Villas → property type
                    'type' => ['selector' => "xpath://*[starts-with(normalize-space(text()), 'Total ')]", 'regex' => 'Total\s+(\w+)'],
                    'bedrooms' => ['selector' => 'xpath://body', 'regex' => '(\d+|one|two|three|four|five|six)[\s-]+bedroom', 'strict' => true],
                    'description' => [
                        'selector' => "xpath://h2[contains(normalize-space(.), 'Description')]/following::p[following::h2[contains(normalize-space(.), 'Gallery')]]",
                        'type' => 'html', 'join' => true,
                    ],
                    'features' => [
                        'selector' => "xpath://h2[contains(normalize-space(.), 'Amenities')]/following::*[not(*)][normalize-space(.) != ''][string-length(normalize-space(.)) < 60][following::h2[contains(normalize-space(.), 'Plans')]]",
                        'type' => 'text', 'multiple' => true, 'strict' => true,
                    ],
                    'nearby' => [
                        'selector' => "xpath://h2[contains(normalize-space(.), 'Location')]/following::*[not(*)][normalize-space(.) != ''][string-length(normalize-space(.)) < 60][following::h2[contains(normalize-space(.), 'Enquiry')]]",
                        'type' => 'text', 'multiple' => true, 'strict' => true,
                    ],
                ],
            ],

            '696-lemon-maria-developers' => [
                'default_city' => 'paphos-en',
                'website' => 'https://lemonmaria.com',
                'entity' => 'project',
                'notes' => 'WordPress real-estate theme; each /property/{slug}/ is a building with a units table.',
                'discovery' => [
                    'type' => 'listing', 'start_urls' => ['https://lemonmaria.com/', 'https://lemonmaria.com/property/'],
                    'link_selector' => 'a', 'include' => '#lemonmaria\.com/property/[^/]+/?$#',
                    'next_selector' => '.pagination a, .page-numbers a', 'max_pages' => 10,
                ],
                'extraction' => [
                    'title' => 'h1',
                    'price' => ['label' => ['Price'], 'strict' => true],
                    'bedrooms' => ['label' => ['Bedrooms']],
                    'city' => ['label' => ['Location']],
                    'type' => ['label' => ['Property Type']],
                    'sale_status' => $status(['Status']),
                    'completion_date' => ['label' => ['Year Built']],
                    'units' => ['table' => 'auto'],
                ],
            ],

            '901-prospecta-development' => [
                'default_city' => 'paphos-en',
                'website' => 'https://prospectadevelopment.com',
                'entity' => 'project',
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://prospectadevelopment.com/development-sitemap1.xml',
                    'include' => '#prospectadevelopment\.com/development/[^/]+/?$#',
                ],
                'extraction' => [
                    'title' => 'h1',
                    'bedrooms' => ['label' => ['Bedroom/s', 'Bedrooms']],
                    'city' => ['label' => ['Location']],
                    'type' => ['label' => ['Type']],
                    'sale_status' => $status(['Availability']),
                    'units' => ['table' => 'auto'],
                ],
            ],

            '880-amandi-homes' => [
                'default_city' => 'paphos-en',
                'website' => 'https://www.amandihomes.com',
                'entity' => 'project',
                'notes' => 'Wix site with a handful of project pages; specs are in PDFs, so mostly title/description/photos.',
                'discovery' => [
                    'type' => 'sitemap', 'url' => 'https://www.amandihomes.com/sitemap.xml',
                    'include' => '#amandihomes\.com/[a-z0-9-]+/?$#', 'exclude' => '#/(privacy|copy-of|blank|contact|about)#',
                ],
                'extraction' => ['title' => 'h1'],
            ],
        ];
    }
}
