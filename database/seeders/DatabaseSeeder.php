<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Page;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Reference data that mirrors the current learnician.com URLs, so old links keep working.
 * Safe to re-run (updateOrCreate everywhere).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $cy = Country::updateOrCreate(['code' => 'cyprus'], [
            'name' => ['en' => 'Cyprus', 'uk' => 'Кіпр', 'ru' => 'Кипр'],
            'locales' => ['en', 'uk', 'ru', 'he'], 'default_locale' => 'en', 'currency' => 'EUR', 'sort' => 1,
        ]);
        $kz = Country::updateOrCreate(['code' => 'kz'], [
            'name' => ['en' => 'Kazakhstan', 'uk' => 'Казахстан', 'ru' => 'Казахстан'],
            'locales' => ['ru'], 'default_locale' => 'ru', 'currency' => 'KZT', 'sort' => 2,
        ]);

        // [en name, uk name, ru name, en slug, uk slug, ru slug, aliases]
        $cyCities = [
            ['Paphos', 'Пафос', 'Пафос', 'paphos-en', 'pafos-ukr', 'paphos', ['pafos', 'paphos']],
            ['Limassol', 'Лімасол', 'Лимассол', 'limassol', 'limassol-ukr', 'limassol-ru', ['lemesos', 'limassol']],
            ['Peyia', 'Пейя', 'Пейя', 'peyia', 'peyia-ukr', 'peyia-ru', ['pegeia', 'peyia', 'coral bay', 'sea caves', 'agios georgios']],
            ['Chloraka', 'Хлорака', 'Хлорака', 'chloraka', 'chloraka-ukr', 'chloraka-rus', ['chlorakas', 'chloraka']],
            ['Yeroskipou', 'Єроскіпу', 'Героскипу', 'yeroskipou', 'eroskipou', 'eroskipu', ['geroskipou', 'yeroskipou']],
            ['Tala', 'Тала', 'Тала', 'tala', 'tala-ukr', 'tala-rus', ['tala']],
            ['Konia', 'Конія', 'Кония', 'konia', 'konia-ukr', 'konia-rus', ['konia']],
            ['Polis', 'Поліс', 'Полис', 'polis', 'polis-ukr', 'polis-rus', ['polis chrysochous', 'polis', 'latchi']],
            ['Larnaca', 'Ларнака', 'Ларнака', 'larnaca', 'larnaca-ukr', 'larnaca-ru', ['larnaka', 'larnaca']],
            ['Nicosia', 'Нікосія', 'Никосия', 'nicosia', 'nicosia-ukr', 'nicosia-ru', ['lefkosia', 'nicosia']],
            ['Ayia Napa', 'Айя-Напа', 'Айя-Напа', 'ayia-napa', 'ayia-napa-ukr', 'ayia-napa-ru', ['agia napa', 'ayia napa', 'protaras', 'famagusta']],
        ];
        foreach ($cyCities as $i => [$en, $uk, $ru, $sEn, $sUk, $sRu, $aliases]) {
            City::updateOrCreate(['country_id' => $cy->id, 'slug->en' => $sEn], [
                'name' => compact('en', 'uk', 'ru'),
                'slug' => ['en' => $sEn, 'uk' => $sUk, 'ru' => $sRu],
                'aliases' => $aliases, 'sort' => $i,
            ]);
        }
        foreach ([['Almaty', 'Алматы', 'almaty'], ['Astana', 'Астана', 'astana'], ['Shymkent', 'Шымкент', 'shymkent']] as $i => [$en, $ru, $slug]) {
            City::updateOrCreate(['country_id' => $kz->id, 'slug->ru' => $slug], [
                'name' => ['en' => $en, 'uk' => $ru, 'ru' => $ru],
                'slug' => ['en' => $slug, 'uk' => $slug, 'ru' => $slug],
                'aliases' => [strtolower($en)], 'sort' => $i,
            ]);
        }

        // Locative forms for meta titles ("in Paphos" / "у Пафосі" / "в Пафосе"). Only filled when empty, so admin edits stay.
        $in = [
            'Cyprus' => ['in Cyprus', 'на Кіпрі', 'на Кипре'], 'Kazakhstan' => ['in Kazakhstan', 'в Казахстані', 'в Казахстане'],
            'Paphos' => ['in Paphos', 'у Пафосі', 'в Пафосе'], 'Limassol' => ['in Limassol', 'у Лімасолі', 'в Лимассоле'],
            'Peyia' => ['in Peyia', 'у Пейї', 'в Пейе'], 'Chloraka' => ['in Chloraka', 'у Хлораці', 'в Хлораке'],
            'Yeroskipou' => ['in Yeroskipou', 'в Єроскіпу', 'в Героскипу'], 'Tala' => ['in Tala', 'у Талі', 'в Тале'],
            'Konia' => ['in Konia', 'у Конії', 'в Конии'], 'Polis' => ['in Polis', 'у Полісі', 'в Полисе'],
            'Larnaca' => ['in Larnaca', 'у Ларнаці', 'в Ларнаке'], 'Nicosia' => ['in Nicosia', 'у Нікосії', 'в Никосии'],
            'Ayia Napa' => ['in Ayia Napa', 'в Айя-Напі', 'в Айя-Напе'], 'Almaty' => ['in Almaty', 'в Алмати', 'в Алматы'],
            'Astana' => ['in Astana', 'в Астані', 'в Астане'], 'Shymkent' => ['in Shymkent', 'у Шимкенті', 'в Шымкенте'],
        ];
        foreach ([...Country::all(), ...City::all()] as $m) {
            if (empty($m->name_in) && isset($in[$m->tr('name', 'en')])) {
                [$en, $uk, $ru] = $in[$m->tr('name', 'en')];
                $m->update(['name_in' => compact('en', 'uk', 'ru')]);
            }
        }

        // [en slug, uk slug, ru slug, en, uk, ru, aliases] — slugs are the ones the old site used.
        $types = [
            ['apartments', 'kvartyry', 'kvartiry', 'Apartments', 'Квартири', 'Квартиры', ['apartment', 'flat', 'penthouse', 'studio', 'апартамент', 'квартир']],
            ['new-build-villas', 'villy-ukr', 'villy-doma', 'Villas', 'Вілли', 'Виллы', ['villa', 'вилл', 'вілл']],
            ['townhouses', 'taunhausy', 'taunhausy', 'Townhouses', 'Таунхауси', 'Таунхаусы', ['townhouse', 'таунхаус']],
            ['maisonettes', 'mezonety', 'mezonety', 'Maisonettes', 'Мезонети', 'Мезонеты', ['maisonette', 'мезонет']],
            ['houses-for-sale', 'budynky', 'doma', 'Houses', 'Будинки', 'Дома', ['house', 'bungalow', 'дом', 'будин']],
        ];
        foreach ($types as $i => [$sEn, $sUk, $sRu, $en, $uk, $ru, $aliases]) {
            PropertyType::updateOrCreate(['slug->en' => $sEn], [
                'name' => compact('en', 'uk', 'ru'),
                'slug' => ['en' => $sEn, 'uk' => $sUk, 'ru' => $sRu],
                'aliases' => $aliases, 'sort' => $i,
            ]);
        }

        // Hebrew: names and "in …" forms (added only where missing, so admin edits stay). URLs use the English slugs.
        $he = [
            'Cyprus' => ['קפריסין', 'בקפריסין'], 'Kazakhstan' => ['קזחסטן', 'בקזחסטן'],
            'Paphos' => ['פאפוס', 'בפאפוס'], 'Limassol' => ['לימסול', 'בלימסול'], 'Peyia' => ['פגייה', 'בפגייה'],
            'Chloraka' => ['כלורקה', 'בכלורקה'], 'Yeroskipou' => ['ירוסקיפו', 'בירוסקיפו'], 'Tala' => ['טאלה', 'בטאלה'],
            'Konia' => ['קוניה', 'בקוניה'], 'Polis' => ['פוליס', 'בפוליס'], 'Larnaca' => ['לרנקה', 'בלרנקה'],
            'Nicosia' => ['ניקוסיה', 'בניקוסיה'], 'Ayia Napa' => ['איה נאפה', 'באיה נאפה'],
            'Apartments' => ['דירות', null], 'Villas' => ['וילות', null], 'Townhouses' => ['בתים טוריים', null],
            'Maisonettes' => ['דירות דופלקס', null], 'Houses' => ['בתים', null],
        ];
        foreach ([...Country::all(), ...City::all(), ...PropertyType::all()] as $m) {
            if (! isset($he[$en = $m->tr('name', 'en')])) {
                continue;
            }
            [$name, $in] = $he[$en];
            $names = $m->name ?? [];
            empty($names['he']) && $m->name = $names + ['he' => $name];
            if ($in !== null && empty(($m->name_in ?? [])['he'])) {
                $m->name_in = ($m->name_in ?? []) + ['he' => $in];
            }
            $m->isDirty() && $m->save();
        }

        // Developers currently listed on learnician.com (legacy slugs keep old URLs alive).
        $devs = [
            ['Olias Homes', '745-olias-homes', 'https://www.oliashomes.com'],
            ['Domenica Group', '760-domenica-group', 'https://www.domenicagroup.com'],
            ['Kuutio Homes', '992-kuutio-homes', null],
            ['Pafilia', '443-pafilia', 'https://www.pafilia.com'],
            ['INEX', 'inex', null],
            ['Korantina Homes', '963-korantina-homes', 'https://www.korantinahomes.com'],
            ['Amandi Homes', '880-amandi-homes', null],
            ['Lemon Maria Developers', '696-lemon-maria-developers', null],
            ['Hadjivasili Bros Developers', '283-hadjivasili-bros-developers', null],
            ['Quality Home Developers', '746-quality-home-developers', null],
            ['Aristodemou Developers', '602-aristodemou-developers', null],
            ['Leptos Estate', '648-leptos-estate', 'https://www.leptosestates.com'],
            ['Island Blue', '608-island-blue', null],
            ['Medousa Developers', '332-medousa', null],
            ['Aristo Developers', 'aristo', 'https://www.aristodevelopers.com'],
            ['AGG Luxury Homes', '362-agg-luxury-homes', null],
            ['Вторичная Недвижимость', '857-vtorichnaq-nedwizhimost', null],
            ['PROSPECTA DEVELOPMENT', '901-prospecta-development', null],
            ['Property Gallery', '477-property-gallery', 'https://cypruspropertygallery.com'],
            ['Antaria Homes', 'antaria-homes', 'https://antariahomes.com'],   // agency: resells several developers' projects
            ['Africanos Properties', 'africanos-properties', 'https://africanosproperties.com'],   // Larnaca
        ];
        foreach ([['Qazaq Stroy', '465-qazaq-stroy'], ['BI Group', '607-bi-group'], ['Bazis-A', '797-bazis-a'],
            ['Exclusive Qurylys', '827-exclusive-qurylys'], ['SABA Group', '866-saba-group-kz']] as $i => [$name, $slug]) {
            $devs[] = [$name, $slug, null, $kz->id];
        }
        foreach ($devs as $i => [$name, $slug, $site]) {
            $dev = Developer::firstOrNew(['slug' => $slug]);
            $dev->fill(['name' => $name, 'country_id' => $devs[$i][3] ?? $cy->id, 'sort' => $i]);
            if (in_array($slug, ['antaria-homes'], true)) {
                $dev->kind = 'agency';          // resells other developers' projects
            }
            $dev->website ??= $site;
            $dev->save();
        }

        foreach ([
            ['en', 'about-us', 'About us'], ['uk', 'about-us', 'Про нас'], ['ru', 'about-us', 'О нас'],
            ['en', 'contact-us', 'Contact us'], ['uk', 'contact-us', 'Контакти'], ['ru', 'contact-us', 'Контакты'],
        ] as [$locale, $slug, $title]) {
            Page::firstOrCreate(['locale' => $locale, 'slug' => $slug], ['title' => $title, 'body' => '<p>' . e($title) . '</p>']);
        }

        User::firstOrCreate(['email' => env('ADMIN_EMAIL', 'admin@learnician.com')], [
            'name' => 'Admin',
            'password' => $pw = env('ADMIN_PASSWORD') ?: Str::password(16, symbols: false),
            'is_admin' => true,
        ]) ->wasRecentlyCreated && $this->command?->warn("Admin created: " . env('ADMIN_EMAIL', 'admin@learnician.com') . " / {$pw}");

        $this->call(ScrapeSourceSeeder::class);
        $this->call(RedirectSeeder::class);
    }
}
