<?php

/*
 * Meta title / description generator (App\Support\Meta).
 *
 * Template syntax:
 *   {placeholder}     — replaced with the value (empty if unknown)
 *   [ … {x} … ]       — optional part: dropped when any placeholder inside is empty,
 *                       or when the city/type it names is already in the listing's own title
 *
 * Admin → SEO → Meta tags overrides any of these per language; an empty field there means "use the default below".
 * Listings can also have a hand-written meta title/description (Admin → Properties/Projects → edit).
 */
return [
    'site' => env('APP_BRAND', 'Spiti.estate'),

    // " | Spiti.estate" is appended to titles that are still short enough after it.
    'append_site' => true,
    'title_max' => 70,
    'description_max' => 160,

    'types' => [
        'property' => [
            'label' => 'Property page',
            'example' => '/cyprus/en/property/123-…',
            'vars' => ['title', 'type', 'type_lc', 'city', 'city_in', 'price', 'bedrooms', 'bedrooms_text', 'area', 'developer', 'project', 'country', 'country_in', 'site'],
        ],
        'project' => [
            'label' => 'Project page',
            'example' => '/cyprus/en/project/45-…',
            'vars' => ['name', 'type', 'type_lc', 'city', 'city_in', 'price_from', 'developer', 'units', 'units_text', 'bedrooms', 'bedrooms_text', 'completion', 'country', 'country_in', 'site'],
        ],
        'properties' => [
            'label' => 'All properties',
            'example' => '/cyprus/en/properties',
            'vars' => ['count', 'count_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'type' => [
            'label' => 'Category: type',
            'example' => '/cyprus/en/properties/apartments',
            'vars' => ['type', 'type_lc', 'count', 'count_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'city' => [
            'label' => 'Category: city',
            'example' => '/cyprus/en/city/paphos-en',
            'vars' => ['city', 'city_in', 'count', 'count_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'type_city' => [
            'label' => 'Category: type + city',
            'example' => '/cyprus/en/properties/apartments/limassol',
            'vars' => ['type', 'type_lc', 'city', 'city_in', 'count', 'count_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'developer' => [
            'label' => 'Developer page',
            'example' => '/cyprus/en/properties/developers/745-olias-homes',
            'vars' => ['developer', 'count', 'count_text', 'projects_count', 'projects_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'agency' => [
            'label' => 'Agency page',
            'example' => '/cyprus/en/properties/agencies/antaria-homes',
            'vars' => ['developer', 'count', 'count_text', 'projects_count', 'projects_text', 'min_price', 'country', 'country_in', 'site'],
        ],
        'projects' => [
            'label' => 'All projects',
            'example' => '/cyprus/en/projects',
            'vars' => ['count', 'projects_text', 'country', 'country_in', 'site'],
        ],
    ],

    'templates' => [
        'property' => [
            'en' => [
                'title' => '{title}[, {city}][ — {price}]',
                'description' => '{type} for sale[ {city_in}][: {bedrooms_text}][, {area} m²][. Price {price}][. Developer: {developer}]. Photos, details and purchase costs on {site}.',
            ],
            'uk' => [
                'title' => '{title}[, {city}][ — {price}]',
                'description' => '{type} у продажу[ {city_in}][: {bedrooms_text}][, {area} м²][. Ціна {price}][. Забудовник: {developer}]. Фото, характеристики та витрати на купівлю — {site}.',
            ],
            'ru' => [
                'title' => '{title}[, {city}][ — {price}]',
                'description' => '{type} в продаже[ {city_in}][: {bedrooms_text}][, {area} м²][. Цена {price}][. Застройщик: {developer}]. Фото, характеристики и расходы на покупку — {site}.',
            ],
            'he' => [
                'title' => '{title}[, {city}][ — {price}]',
                'description' => '{type} למכירה[ {city_in}][: {bedrooms_text}][, {area} מ"ר][. מחיר {price}][. יזם: {developer}]. תמונות, פרטים ועלויות רכישה — {site}.',
            ],
        ],
        'project' => [
            'en' => [
                'title' => '{name}[ — {type}][ {city_in}][ from {price_from}]',
                'description' => 'New-build project {name}[ {city_in}][ by {developer}][: {units_text}][, {bedrooms_text}][, completion {completion}][. Prices from {price_from}]. Photos, details and available units on {site}.',
            ],
            'uk' => [
                'title' => '{name}[ — {type}][ {city_in}][ від {price_from}]',
                'description' => 'Новобудова {name}[ {city_in}][ від забудовника {developer}][: {units_text}][, {bedrooms_text}][, здача {completion}][. Ціни від {price_from}]. Фото, характеристики та вільні об\'єкти — {site}.',
            ],
            'ru' => [
                'title' => '{name}[ — {type}][ {city_in}][ от {price_from}]',
                'description' => 'Новостройка {name}[ {city_in}][ от застройщика {developer}][: {units_text}][, {bedrooms_text}][, сдача {completion}][. Цены от {price_from}]. Фото, характеристики и свободные объекты — {site}.',
            ],
            'he' => [
                'title' => '{name}[ — {type}][ {city_in}][ החל מ־{price_from}]',
                'description' => 'פרויקט חדש {name}[ {city_in}][ של היזם {developer}][: {units_text}][, {bedrooms_text}][, מסירה {completion}][. מחירים החל מ־{price_from}]. תמונות, פרטים ויחידות זמינות — {site}.',
            ],
        ],
        'properties' => [
            'en' => [
                'title' => 'New-build properties {country_in}[ from {min_price}] — buy from developers',
                'description' => '{count_text} from developers {country_in}[, prices from {min_price}]. Apartments, villas and townhouses with photos, prices and floor plans — {site}.',
            ],
            'uk' => [
                'title' => 'Новобудови {country_in}[ від {min_price}] — купити від забудовника',
                'description' => '{count_text} від забудовників {country_in}[, ціни від {min_price}]. Квартири, вілли й таунхауси з фото, цінами та плануваннями — {site}.',
            ],
            'ru' => [
                'title' => 'Новостройки {country_in}[ от {min_price}] — купить у застройщика',
                'description' => '{count_text} от застройщиков {country_in}[, цены от {min_price}]. Квартиры, виллы и таунхаусы с фото, ценами и планировками — {site}.',
            ],
            'he' => [
                'title' => 'נדל"ן חדש מקבלן {country_in}[ החל מ־{min_price}]',
                'description' => '{count_text} מיזמים {country_in}[, מחירים החל מ־{min_price}]. דירות, וילות ובתים עם תמונות, מחירים ותוכניות — {site}.',
            ],
        ],
        'type' => [
            'en' => [
                'title' => '{type} for sale {country_in}[ from {min_price}]',
                'description' => '{count_text}: {type_lc} for sale {country_in} directly from developers[, prices from {min_price}]. Photos, floor plans and prices — {site}.',
            ],
            'uk' => [
                'title' => '{type} {country_in}[ від {min_price}] — новобудови від забудовників',
                'description' => '{count_text}: {type_lc} {country_in} від забудовників[, ціни від {min_price}]. Фото, планування та ціни — {site}.',
            ],
            'ru' => [
                'title' => '{type} {country_in}[ от {min_price}] — новостройки от застройщиков',
                'description' => '{count_text}: {type_lc} {country_in} от застройщиков[, цены от {min_price}]. Фото, планировки и цены — {site}.',
            ],
            'he' => [
                'title' => '{type} למכירה {country_in}[ החל מ־{min_price}]',
                'description' => '{count_text}: {type} למכירה {country_in} ישירות מהיזמים[, מחירים החל מ־{min_price}]. תמונות, תוכניות ומחירים — {site}.',
            ],
        ],
        'city' => [
            'en' => [
                'title' => 'New-build properties for sale {city_in}, {country}[ from {min_price}]',
                'description' => '{count_text} {city_in}, {country} from developers[, prices from {min_price}]. Apartments, villas and townhouses with photos and prices — {site}.',
            ],
            'uk' => [
                'title' => 'Новобудови {city_in}, {country}[ від {min_price}] — купити нерухомість',
                'description' => '{count_text} {city_in} від забудовників[, ціни від {min_price}]. Квартири, вілли й таунхауси з фото та цінами — {site}.',
            ],
            'ru' => [
                'title' => 'Новостройки {city_in}, {country}[ от {min_price}] — купить недвижимость',
                'description' => '{count_text} {city_in} от застройщиков[, цены от {min_price}]. Квартиры, виллы и таунхаусы с фото и ценами — {site}.',
            ],
            'he' => [
                'title' => 'נדל"ן חדש למכירה {city_in}, {country}[ החל מ־{min_price}]',
                'description' => '{count_text} {city_in} מיזמים[, מחירים החל מ־{min_price}]. דירות, וילות ובתים עם תמונות ומחירים — {site}.',
            ],
        ],
        'type_city' => [
            'en' => [
                'title' => '{type} for sale {city_in}, {country}[ from {min_price}]',
                'description' => '{count_text}: {type_lc} {city_in}, {country}[, prices from {min_price}]. New-builds from developers with photos and floor plans — {site}.',
            ],
            'uk' => [
                'title' => '{type} {city_in}, {country}[ від {min_price}] — новобудови',
                'description' => '{count_text}: {type_lc} {city_in}[, ціни від {min_price}]. Новобудови від забудовників з фото та плануваннями — {site}.',
            ],
            'ru' => [
                'title' => '{type} {city_in}, {country}[ от {min_price}] — новостройки',
                'description' => '{count_text}: {type_lc} {city_in}[, цены от {min_price}]. Новостройки от застройщиков с фото и планировками — {site}.',
            ],
            'he' => [
                'title' => '{type} למכירה {city_in}, {country}[ החל מ־{min_price}]',
                'description' => '{count_text}: {type} {city_in}, {country}[, מחירים החל מ־{min_price}]. נדל"ן חדש מיזמים עם תמונות ותוכניות — {site}.',
            ],
        ],
        'developer' => [
            'en' => [
                'title' => '{developer} — new-build projects and prices[ from {min_price}]',
                'description' => '{developer}: {count_text}[, {projects_text}][, prices from {min_price}]. All properties with photos, prices and availability — {site}.',
            ],
            'uk' => [
                'title' => '{developer} — новобудови та ціни[ від {min_price}]',
                'description' => '{developer}: {count_text}[, {projects_text}][, ціни від {min_price}]. Усі об\'єкти забудовника з фото, цінами та наявністю — {site}.',
            ],
            'ru' => [
                'title' => '{developer} — новостройки и цены[ от {min_price}]',
                'description' => '{developer}: {count_text}[, {projects_text}][, цены от {min_price}]. Все объекты застройщика с фото, ценами и наличием — {site}.',
            ],
            'he' => [
                'title' => '{developer} — פרויקטים חדשים ומחירים[ החל מ־{min_price}]',
                'description' => '{developer}: {count_text}[, {projects_text}][, מחירים החל מ־{min_price}]. כל הנכסים עם תמונות, מחירים וזמינות — {site}.',
            ],
        ],
        'agency' => [
            'en' => [
                'title' => '{developer} — new-build projects {country_in}[ from {min_price}]',
                'description' => '{developer}, real estate agency {country_in}: [{projects_text}, ]{count_text}[, prices from {min_price}]. Photos, prices and availability — {site}.',
            ],
            'uk' => [
                'title' => '{developer} — новобудови {country_in}[ від {min_price}]',
                'description' => '{developer}, агенція нерухомості {country_in}: [{projects_text}, ]{count_text}[, ціни від {min_price}]. Фото, ціни та наявність — {site}.',
            ],
            'ru' => [
                'title' => '{developer} — новостройки {country_in}[ от {min_price}]',
                'description' => '{developer}, агентство недвижимости {country_in}: [{projects_text}, ]{count_text}[, цены от {min_price}]. Фото, цены и наличие — {site}.',
            ],
            'he' => [
                'title' => '{developer} — פרויקטים חדשים {country_in}[ החל מ־{min_price}]',
                'description' => '{developer}, סוכנות נדל"ן {country_in}: [{projects_text}, ]{count_text}[, מחירים החל מ־{min_price}]. תמונות, מחירים וזמינות — {site}.',
            ],
        ],
        'projects' => [
            'en' => [
                'title' => 'New-build projects {country_in}',
                'description' => '{projects_text} from developers {country_in}: locations, completion dates, prices and available units — {site}.',
            ],
            'uk' => [
                'title' => 'Житлові комплекси та проєкти новобудов {country_in}',
                'description' => '{projects_text} від забудовників {country_in}: розташування, терміни здачі, ціни та вільні об\'єкти — {site}.',
            ],
            'ru' => [
                'title' => 'Жилые комплексы и проекты новостроек {country_in}',
                'description' => '{projects_text} от застройщиков {country_in}: расположение, сроки сдачи, цены и свободные объекты — {site}.',
            ],
            'he' => [
                'title' => 'פרויקטים חדשים {country_in}',
                'description' => '{projects_text} של יזמים {country_in}: מיקום, מועדי מסירה, מחירים ויחידות זמינות — {site}.',
            ],
        ],
    ],
];
