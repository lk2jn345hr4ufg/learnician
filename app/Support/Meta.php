<?php

namespace App\Support;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\MetaTemplate;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Meta title/description generator: templates (config/seo.php, overridable in Admin → SEO → Meta tags)
 * filled with the page's data. Returns ['title' => full <title>, 'description' => …].
 */
class Meta
{
    // ---- page builders -------------------------------------------------

    public static function forProperty(Property $p, Country $market): array
    {
        $vars = self::base($market) + [
            'title' => $p->tr('title'),
            'price' => $p->price > 0 ? money($p->price, $p->currency) : '',
            'bedrooms' => $p->bedrooms ?: '',
            'bedrooms_text' => $p->bedrooms ? trans_choice('site.meta.bedrooms', $p->bedrooms) : '',
            'area' => $p->area_covered ? num($p->area_covered) : '',
            'developer' => $p->developer?->isAgency() ? '' : $p->developer?->name,
            'project' => $p->project?->tr('name'),
        ] + self::typeVars($p->type) + self::cityVars($p->city);

        return self::render('property', $vars, $p);
    }

    public static function forProject(Project $p, Country $market): array
    {
        $min = $p->bedrooms_min;
        $max = $p->bedrooms_max ?: $min;
        $vars = self::base($market) + [
            'name' => $p->tr('name'),
            'price_from' => $p->price_from > 0 ? money($p->price_from, $p->currency) : '',
            'developer' => $p->developer?->isAgency() ? '' : $p->developer?->name,
            'units' => $p->units_total ?: '',
            'units_text' => $p->units_total ? trans_choice('site.meta.units', $p->units_total) : '',
            'bedrooms' => $min ? ($max != $min ? "{$min}–{$max}" : (string) $min) : '',
            'bedrooms_text' => $min ? trans_choice('site.meta.bedrooms', $max, ['count' => $max != $min ? "{$min}–{$max}" : $min]) : '',
            'completion' => $p->completion_date ? self::lower($p->completion_date->translatedFormat('F Y')) : '',
        ] + self::typeVars($p->type) + self::cityVars($p->city);

        return self::render('project', $vars, $p);
    }

    /**
     * Catalog pages: all properties / type / city / type+city.
     * $query is the (unpaginated) listing query, used for the lowest price.
     */
    public static function forListing(Country $market, ?PropertyType $type, ?City $city, Builder $query, int $count, int $page = 1): array
    {
        $kind = match (true) {
            $type && $city => 'type_city',
            (bool) $type => 'type',
            (bool) $city => 'city',
            default => 'properties',
        };
        $vars = self::base($market) + self::count($query, $count, $market) + self::typeVars($type) + self::cityVars($city);

        return self::render($kind, $vars, null, $page);
    }

    public static function forDeveloper(Developer $d, Country $market, Builder $query, int $count, int $projects, int $page = 1): array
    {
        $vars = self::base($market) + self::count($query, $count, $market) + [
            'developer' => $d->name,
            'projects_count' => $projects ?: '',
            'projects_text' => $projects ? trans_choice('site.meta.projects', $projects) : '',
        ];

        return self::render($d->isAgency() ? 'agency' : 'developer', $vars, null, $page);
    }

    public static function forProjects(Country $market, int $count, int $page = 1): array
    {
        $vars = self::base($market) + [
            'count' => $count,
            'projects_text' => trans_choice('site.meta.projects', $count),
        ];

        return self::render('projects', $vars, null, $page);
    }

    // ---- engine --------------------------------------------------------

    /** Template for a page type in the current locale: admin value → config default (locale → en). */
    public static function template(string $type, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $db = MetaTemplate::map()["$type.$locale"] ?? [];
        $def = config("seo.templates.$type.$locale") ?? config("seo.templates.$type.en") ?? ['title' => '', 'description' => ''];

        return [
            'title' => trim((string) ($db['title'] ?? '')) ?: $def['title'],
            'description' => trim((string) ($db['description'] ?? '')) ?: $def['description'],
        ];
    }

    public static function render(string $type, array $vars, ?Model $model = null, int $page = 1): array
    {
        $tpl = self::template($type);
        $locale = app()->getLocale();

        // Hand-written meta on the listing wins (placeholders still work there; no " | site" added to it).
        $manualTitle = $model ? self::strict($model, 'meta_title', $locale) : null;
        if ($model) {
            $tpl['title'] = $manualTitle ?? $tpl['title'];
            $tpl['description'] = self::strict($model, 'meta_description', $locale) ?? $tpl['description'];
        }

        $title = self::fill($tpl['title'], $vars, true);
        $description = self::fill($tpl['description'], $vars);

        if ($page > 1) {
            $title .= ' — ' . __('site.meta.page', ['n' => $page]);
            $description = __('site.meta.page', ['n' => $page]) . '. ' . $description;
        }

        $site = config('seo.site');
        if (config('seo.append_site') && ! $manualTitle && $site && mb_stripos($title, $site) === false
            && mb_strlen($title) + mb_strlen($site) + 3 <= config('seo.title_max', 70)) {
            $title .= ' | ' . $site;
        }

        return [
            'title' => $title,
            'description' => self::limit($description, config('seo.description_max', 160)),
        ];
    }

    /**
     * Fill a template. [optional parts] vanish when a placeholder inside is empty, and (for titles) when the
     * city/type they mention is already part of the listing's own title (no "Villa in Paphos, Paphos").
     */
    public static function fill(string $template, array $vars, bool $dedupeOwnTitle = false): string
    {
        $own = $dedupeOwnTitle ? trim((string) ($vars['title'] ?? $vars['name'] ?? '')) : '';
        $dedupe = ['city' => 'city', 'city_in' => 'city', 'type' => 'type', 'type_lc' => 'type'];

        $out = preg_replace_callback('/\[([^\[\]]*)\]/u', function ($m) use ($vars, $own, $dedupe) {
            preg_match_all('/\{(\w+)\}/u', $m[1], $ph);
            foreach ($ph[1] as $key) {
                $value = trim((string) ($vars[$key] ?? ''));
                if ($value === '') {
                    return '';
                }
                if ($own !== '' && isset($dedupe[$key]) && ! str_contains($m[1], '{title}') && ! str_contains($m[1], '{name}')) {
                    // the city/type in any language ("Peyia" in a RU page whose city is "Пейя")
                    foreach ($vars['_names'][$dedupe[$key]] ?? [$vars[$dedupe[$key]] ?? ''] as $name) {
                        if (($name = trim((string) $name)) !== '' && mb_stripos($own, $name) !== false) {
                            return '';
                        }
                    }
                }
            }

            return $m[1];
        }, $template);

        $out = preg_replace_callback('/\{(\w+)\}/u', fn ($m) => trim((string) ($vars[$m[1]] ?? '')), $out);

        // Tidy whatever empty placeholders left behind.
        $out = preg_replace('/\s+/u', ' ', $out);
        $out = preg_replace('/\s+([,.:;!?])/u', '$1', $out);
        $out = preg_replace('/([,:;])(?:\s*[,:;.])+/u', '$1', $out);
        $out = preg_replace('/\.(?:\s*\.)+/u', '.', $out);
        $out = preg_replace('/^[\s,.:;—–|-]+|[\s,:;—–|-]+$/u', '', $out);

        return trim($out);
    }

    public static function limit(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:—–-") . '…';
    }

    // ---- variables -----------------------------------------------------

    private static function base(Country $market): array
    {
        return [
            'site' => config('seo.site'),
            'country' => $market->tr('name'),
            'country_in' => self::inForm($market),
        ];
    }

    private static function typeVars(?PropertyType $type): array
    {
        $name = $type?->tr('name');

        return ['type' => $name, 'type_lc' => $name ? self::lower($name) : ''];
    }

    private static function cityVars(?City $city): array
    {
        return [
            'city' => $city?->tr('name'), 'city_in' => $city ? self::inForm($city) : '',
            '_names' => ['city' => array_values(array_filter((array) ($city?->name ?? [])))],
        ];
    }

    private static function count(Builder $query, int $count, Country $market): array
    {
        $min = (clone $query)->reorder()->where('price', '>', 0)->min('price');

        return [
            'count' => $count,
            'count_text' => trans_choice('site.meta.properties', $count),
            'min_price' => $min ? money($min, $market->currency ?: 'EUR') : '',
        ];
    }

    /** "in Paphos" / "у Пафосі" / "в Пафосе": the name_in field, else a plain preposition + name. */
    private static function inForm(City|Country $m): string
    {
        $locale = app()->getLocale();
        if ($v = self::strict($m, 'name_in', $locale)) {
            return $v;
        }

        $name = (string) $m->tr('name');
        if ($locale === 'he' && ! preg_match('/\p{Hebrew}/u', $name)) {
            return 'ב־' . $name;   // Hebrew prefix before a Latin name needs a maqaf
        }

        return __('site.meta.in', ['name' => $name]);
    }

    /** A translation for exactly this locale (no fallback to other languages). */
    private static function strict(Model $m, string $attr, string $locale): ?string
    {
        $v = $m->getAttribute($attr);
        $v = is_array($v) ? ($v[$locale] ?? null) : null;

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /** Lower-case the first letter only ("New-build villas" → "new-build villas", keeps "TV"). */
    private static function lower(string $s): string
    {
        return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }
}
