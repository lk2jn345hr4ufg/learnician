<?php

namespace App\Scraping;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Turns one HTML page into a flat array of listing fields.
 *
 * Order of precedence for each field: explicit rule from the source config → schema.org JSON-LD
 * → OpenGraph/meta tags → label heuristics ("Bedrooms: 3") → text heuristics.
 *
 * A rule is either a CSS selector string, or an object:
 *   {"selector": ".price", "attr": "content|data-price", "regex": "([\\d.,]+)", "multiple": false,
 *    "type": "text|number|int|html|url|date|list", "map": {"sold": "sold"}, "label": "Bedrooms",
 *    "value": "constant", "default": "x"}
 * Selectors are CSS, or XPath when prefixed with "xpath:".
 */
class Extractor
{
    private const TYPES = [
        'price' => 'price', 'bedrooms' => 'int', 'bathrooms' => 'int', 'floor' => 'int',
        'area_covered' => 'number', 'area_veranda' => 'number', 'area_plot' => 'number',
        'lat' => 'number', 'lng' => 'number', 'distance_to_sea' => 'int',
        'images' => 'url', 'description' => 'html', 'units_total' => 'int', 'bedrooms_max' => 'int', 'completion_date' => 'date', 'features' => 'list',
    ];

    private const LABELS = [
        'bedrooms' => ['bedrooms', 'bedroom', 'beds', 'спальни', 'спальн', 'спалень', 'кол-во спален'],
        'bathrooms' => ['bathrooms', 'bathroom', 'baths', 'ванные', 'санузл', 'ванн'],
        'area_covered' => ['covered area', 'internal area', 'total covered area', 'living area', 'indoor area', 'общая площадь', 'крытая площадь', 'площадь', 'площа'],
        'area_veranda' => ['veranda', 'verandas', 'covered veranda', 'terrace', 'веранд', 'терас'],
        'area_plot' => ['plot', 'plot area', 'land area', 'участок', 'ділянк'],
        'floor' => ['floor', 'этаж', 'поверх'],
        'completion_date' => ['completion', 'completion date', 'delivery', 'handover', 'сдача', 'завершение', 'здача'],
        'distance_to_sea' => ['to the sea', 'distance to sea', 'from the sea', 'sea distance', 'до моря'],
        'construction_status' => ['construction status', 'construction stage', 'статус строительства', 'стадия строительства', 'статус будівництва'],
    ];

    /** @return array<string,mixed> */
    /** Raw HTML of the page being extracted (for Next.js "rsc" rules). */
    private string $html = '';
    private ?string $rscText = null;

    public function extract(string $html, string $url, array $rules = []): array
    {
        $this->html = $html;
        $this->rscText = null;
        $crawler = new Crawler($html, $url);
        $ld = $this->jsonLd($crawler);
        $data = [];

        foreach (config('scraper.fields') as $field) {
            $value = null;
            if (array_key_exists($field, $rules) && $rules[$field] !== null && $rules[$field] !== '') {
                $value = $this->applyRule($crawler, $rules[$field], $field, $url);
            }
            if ($this->isEmpty($value) && ! ($rules[$field]['strict'] ?? false)) {
                $value = $this->auto($crawler, $ld, $field, $url);
            }
            if (! $this->isEmpty($value)) {
                $data[$field] = $value;
            }
        }

        if (! empty($rules['units'])) {
            $units = ! empty($rules['units']['rsc'])
                ? $this->rscUnits((array) $rules['units'])
                : $this->unitsTable($crawler, (array) $rules['units']);
            if ($units) {
                $data['units'] = $units;
            }
        }

        // Extra custom fields from the config (e.g. "external_id") are kept as-is.
        foreach ($rules as $field => $rule) {
            if (! in_array($field, config('scraper.fields'), true) && $field !== 'units' && ! str_starts_with($field, '_')) {
                $v = $this->applyRule($crawler, $rule, $field, $url);
                if (! $this->isEmpty($v)) {
                    $data[$field] = $v;
                }
            }
        }

        if (isset($data['images'])) {
            $data['images'] = array_map(fn ($i) => is_string($i) ? Url::fullSize($i) : $i, (array) $data['images']);
            $data['images'] = array_values(array_unique(array_filter($data['images'], fn ($i) => is_string($i) && preg_match('#^https?://#', $i) && ! preg_match('#\.(svg)(\?|$)|logo|icon|placeholder|blank\.#i', $i))));
            $data['images'] = array_slice($data['images'], 0, 40);
        }
        $data['currency'] ??= 'EUR';
        $data['sale_status'] ??= 'available';
        $data['source_url'] = $url;

        return $data;
    }

    private function isEmpty(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    public function applyRule(Crawler $crawler, string|array $rule, string $field, string $url): mixed
    {
        if (is_string($rule)) {
            $rule = ['selector' => $rule];
        }
        $type = $rule['type'] ?? self::TYPES[$field] ?? 'text';
        $multiple = $rule['multiple'] ?? in_array($field, ['images', 'features'], true);

        if (array_key_exists('value', $rule)) {
            $raw = [$rule['value']];
        } elseif (! empty($rule['rsc'])) {
            // Next.js App Router data: {"rsc": "vm.price"} — dot path into the JSON object embedded in the page
            $raw = [];
            foreach ((array) $rule['rsc'] as $path) {              // several paths are merged: ["vm.features", "vm.amenities"]
                $v = $this->rsc($path);
                $raw = array_merge($raw, is_array($v) ? array_values(array_filter($v, 'is_scalar')) : ($v === null ? [] : [$v]));
            }
            $raw = array_values(array_filter($raw, fn ($x) => ! self::isPlaceholder((string) $x)));
        } elseif (($rule['from'] ?? null) === 'url') {
            $raw = [$url];                           // e.g. {"from":"url","regex":"/all/[^/]+/([^/]+)/","type":"title"}
        } elseif (! empty($rule['label'])) {
            $raw = array_filter([$this->byLabel($crawler, (array) $rule['label'])]);
        } elseif (! empty($rule['selector'])) {
            $nodes = Selector::filter($crawler, $rule['selector']);
            $attrs = isset($rule['attr']) ? explode('|', $rule['attr']) : ($type === 'url' ? ['data-src', 'data-lazy-src', 'data-full', 'href', 'src', 'content'] : []);
            $raw = $nodes->each(function (Crawler $n) use ($attrs, $type) {
                foreach ($attrs as $a) {
                    $v = $a === 'srcset' ? $this->largestFromSrcset($n->attr('srcset')) : $n->attr(trim($a));
                    if ($v !== null && $v !== '') {
                        return $v;
                    }
                }
                if ($attrs && $n->attr('style') && preg_match('/url\([\'"]?([^\'")]+)/', $n->attr('style'), $m)) {
                    return $m[1];
                }

                return $type === 'html' ? $n->html() : $n->text('', true);
            });
        } else {
            return null;
        }

        $values = [];
        foreach ($raw as $r) {
            if ($r === null) {
                continue;
            }
            $r = (string) $r;
            if (! empty($rule['regex'])) {
                if (! preg_match(Discovery::regex($rule['regex']), $r, $m)) {
                    continue;
                }
                $r = $m[1] ?? $m[0];
            }
            if (! empty($rule['map'])) {
                $mapped = null;
                foreach ($rule['map'] as $needle => $to) {
                    if (mb_stripos($r, (string) $needle) !== false) {
                        $mapped = $to;
                        break;
                    }
                }
                $r = $mapped ?? ($rule['default'] ?? null);
                if ($r === null) {
                    continue;
                }
            }
            $v = $this->cast($r, $type, $url);
            if (! $this->isEmpty($v)) {
                $values[] = $v;
            }
        }
        if (! empty($rule['join']) && $values) {
            // several paragraphs/blocks → one value
            $glue = is_string($rule['join']) ? $rule['join'] : ($type === 'html' ? "\n" : ' ');

            return implode($glue, array_map(fn ($v) => is_array($v) ? implode(' ', $v) : (string) $v, $values));
        }
        if (! $values && isset($rule['default'])) {
            $values[] = $rule['default'];
        }
        if ($type === 'list') {
            $values = array_merge(...array_map(fn ($v) => (array) $v, $values ?: [[]]));
            $multiple = true;
        }

        return $multiple ? array_values(array_unique($values, SORT_REGULAR)) : ($values[0] ?? null);
    }

    public function cast(mixed $v, string $type, string $url): mixed
    {
        if (is_array($v)) {
            return $v;
        }
        $v = trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5));

        return match ($type) {
            'number' => Normalizer::number($v),
            'price' => Normalizer::price($v),
            'title' => ($t = trim(preg_replace('/[-_]+/', ' ', urldecode($v)))) === '' ? null : mb_convert_case($t, MB_CASE_TITLE),
            'int' => ($n = Normalizer::number($v)) === null ? null : (int) round($n),
            'url' => $v === '' ? null : Url::absolute($v, $url),
            'html' => Normalizer::html($v),
            'date' => Normalizer::date($v),
            'list' => array_values(array_filter(array_map('trim', preg_split('/\s*[\n•;|]\s*/u', $v)))),
            default => preg_replace('/\s+/u', ' ', $v),
        };
    }

    private function auto(Crawler $c, array $ld, string $field, string $url): mixed
    {
        $meta = fn (string $name) => $this->first($c, "meta[property=\"{$name}\"], meta[name=\"{$name}\"]", 'content');

        switch ($field) {
            case 'title':
                return $ld['name'] ?? $meta('og:title') ?? $this->first($c, 'h1') ?? $this->first($c, 'title');
            case 'description':
                $d = $ld['description'] ?? $meta('og:description') ?? $meta('description');

                return $d ? Normalizer::html($d) : $this->mainText($c);
            case 'images':
                $imgs = array_merge((array) ($ld['image'] ?? []), $c->filter('meta[property="og:image"]')->each(fn ($n) => $n->attr('content')));
                $imgs = array_map(fn ($i) => is_array($i) ? ($i['url'] ?? $i['contentUrl'] ?? null) : $i, $imgs);
                // Most sites only put ONE picture in og:image — the gallery itself is in the HTML.
                $imgs = array_merge($imgs, $this->galleryImages($c));

                return array_values(array_unique(array_filter(array_map(fn ($i) => $i ? Url::absolute(trim($i), $url) : null, $imgs))));
            case 'price':
                $p = $ld['offers']['price'] ?? $ld['offers']['lowPrice'] ?? $ld['offers'][0]['price'] ?? $this->first($c, '[itemprop="price"]', 'content') ?? $meta('product:price:amount');
                if ($p !== null) {
                    return Normalizer::number((string) $p);
                }

                return Normalizer::priceFromText($this->first($c, 'main') ?? $this->first($c, 'body') ?? '');
            case 'currency':
                return $ld['offers']['priceCurrency'] ?? $meta('product:price:currency');
            case 'lat':
            case 'lng':
                $geo = $ld['geo'] ?? $ld['address']['geo'] ?? null;
                if ($geo) {
                    return Normalizer::number((string) ($geo[$field === 'lat' ? 'latitude' : 'longitude'] ?? ''));
                }
                $coords = $this->mapCoords($c);

                return $coords ? $coords[$field === 'lat' ? 0 : 1] : null;
            case 'address':
                $a = $ld['address'] ?? null;
                if (is_array($a)) {
                    return trim(implode(', ', array_filter([$a['streetAddress'] ?? null, $a['addressLocality'] ?? null, $a['addressRegion'] ?? null])), ', ') ?: null;
                }

                return is_string($a) ? $a : null;
            case 'city':
                $a = $ld['address'] ?? null;

                return is_array($a) ? ($a['addressLocality'] ?? $a['addressRegion'] ?? null) : null;
            case 'bedrooms':
                if (isset($ld['numberOfRooms']) || isset($ld['numberOfBedrooms'])) {
                    return (int) ($ld['numberOfBedrooms'] ?? $ld['numberOfRooms']);
                }
                // fall through to label heuristics
            default:
                if (isset(self::LABELS[$field])) {
                    $v = $this->byLabel($c, self::LABELS[$field]);

                    return $v === null ? null : $this->cast($v, self::TYPES[$field] ?? 'text', $url);
                }
        }

        return null;
    }

    /** Header text → unit field. First match wins, so more specific names come first. */
    private const UNIT_COLUMNS = [
        'bedrooms' => ['bedroom', 'beds', 'bed', 'спальн'],
        'bathrooms' => ['bathroom', 'baths', 'bath', 'ванн', 'санузл'],
        'area_veranda' => ['veranda', 'terrace', 'balcon', 'веранд', 'терас'],
        'area_plot' => ['plot', 'land', 'участ', 'ділян'],
        'area_covered' => ['covered', 'internal', 'total area', 'area', 'size', 'm2', 'm²', 'площ'],
        'price' => ['price', 'цена', 'ціна'],
        'sale_status' => ['availability', 'status', 'available', 'статус', 'наличие'],
        'floor' => ['floor', 'level', 'этаж', 'поверх'],
        'unit' => ['unit', 'no.', 'number', 'apt', 'residence', 'villa', 'ref', '№', 'номер'],
        'type' => ['type', 'тип', 'model'],
    ];

    /**
     * Reads a "units / availability" table on a project page into rows:
     * [{"type":"Apartment","floor":2,"bedrooms":3,"bathrooms":2,"sale_status":"available",...}, …]
     * Rule: {"table": "auto" | "<css selector>", "columns": {"bedrooms": ["Beds"]}} — columns optional.
     *
     * @return list<array<string,mixed>>
     */
    public function unitsTable(Crawler $c, array $rule): array
    {
        if (! empty($rule['cards'])) {
            return $this->unitCards($c, $rule);
        }
        $selector = $rule['table'] ?? 'auto';
        $columns = array_merge(self::UNIT_COLUMNS, array_map(fn ($v) => (array) $v, $rule['columns'] ?? []));
        $tables = $selector === 'auto' ? $c->filter('table') : Selector::filter($c, $selector);

        foreach ($tables as $table) {
            $t = new Crawler($table, $c->getUri());
            $headerCells = $t->filter('thead th, thead td');
            if (! $headerCells->count()) {
                $headerCells = $t->filter('tr')->first()->filter('th, td');
            }
            $headers = $headerCells->each(fn (Crawler $h) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $h->text('')))));

            // map column index → field
            $map = [];
            foreach ($headers as $i => $h) {
                foreach ($columns as $field => $needles) {
                    if (in_array($field, $map, true)) {
                        continue;
                    }
                    foreach ($needles as $n) {
                        if ($h !== '' && str_contains($h, mb_strtolower($n))) {
                            $map[$i] = $field;
                            break 2;
                        }
                    }
                }
            }
            $known = array_intersect($map, ['bedrooms', 'bathrooms', 'area_covered', 'price', 'sale_status', 'floor']);
            if (count($known) < 2) {
                continue;                       // not a units table (e.g. a layout table)
            }

            $rows = [];
            foreach ($t->filter('tbody tr, tr') as $k => $tr) {
                $cells = (new Crawler($tr))->filter('td');
                if (! $cells->count()) {
                    continue;                   // header row
                }
                $vals = $cells->each(fn (Crawler $td) => trim(preg_replace('/\s+/u', ' ', $td->text(''))));
                $row = [];
                foreach ($map as $i => $field) {
                    $v = $vals[$i] ?? '';
                    if ($v === '' || in_array($v, ['-', '–', '—', 'n/a', 'N/A'], true)) {
                        continue;
                    }
                    $row[$field] = match ($field) {
                        'bedrooms', 'bathrooms' => preg_match('/studio/i', $v) ? 0 : (($n = Normalizer::number($v)) === null ? null : (int) $n),
                        'floor' => self::floorNumber($v),
                        'price' => Normalizer::price($v),
                        'area_covered', 'area_veranda', 'area_plot' => Normalizer::number($v),
                        'sale_status' => self::unitStatus($v),
                        default => $v,
                    };
                }
                // "Price" column saying SOLD / RESERVED / AVAILABLE instead of a number
                if (! isset($row['sale_status']) && ($pi = array_search('price', $map, true)) !== false
                    && ($pv = $vals[$pi] ?? '') !== '' && ! preg_match('/\d/', $pv) && preg_match('/\pL{3,}/u', $pv)) {
                    $row['sale_status'] = self::unitStatus($pv);
                }
                $row = array_filter($row, fn ($v) => $v !== null && $v !== '');
                if ($row) {
                    $rows[] = $row;
                }
            }
            if ($rows) {
                return $rows;
            }
        }

        return [];
    }

    /**
     * Units shown as repeated cards with label/value pairs instead of a table.
     * Rule: {"cards": ".item-lots", "name": ".item-lots__caption", "feature": ".item-lots__feature",
     *        "label": ".item-lots__feature-label", "value": ".item-lots__feature-text",
     *        "price": ".item-lots__price", "status": ".item-lots__label"}
     * Labels are matched like table headers ("Bedrooms", "Internal area", "Plot area" …); "price per m2" is ignored,
     * several veranda fields are added up. A price text like "Sold"/"Reserved" sets the status.
     *
     * @return list<array<string,mixed>>
     */
    public function unitCards(Crawler $c, array $rule): array
    {
        $columns = array_merge(self::UNIT_COLUMNS, array_map(fn ($v) => (array) $v, $rule['columns'] ?? []));
        $text = fn (Crawler $n) => trim(preg_replace('/\s+/u', ' ', $n->text('')));
        $rows = [];

        foreach (Selector::filter($c, $rule['cards']) as $node) {
            $card = new Crawler($node, $c->getUri());
            $row = [];
            if (! empty($rule['name']) && ($n = Selector::filter($card, $rule['name']))->count()) {
                $row['unit'] = $text($n->first());
            }

            foreach (Selector::filter($card, $rule['feature'] ?? '*') as $f) {
                $f = new Crawler($f, $c->getUri());
                $label = ($l = Selector::filter($f, $rule['label'] ?? '*:first-child'))->count() ? mb_strtolower($text($l->first())) : '';
                $value = ($v = Selector::filter($f, $rule['value'] ?? '*:last-child'))->count() ? $text($v->first()) : '';
                // "Unit specification: 3 Bed" — a label that says nothing: read the value instead ("3 bed")
                if (in_array($label, array_map('mb_strtolower', (array) ($rule['generic'] ?? [])), true)) {
                    $label = mb_strtolower($value);
                }
                if ($label === '' || $value === '' || preg_match('/per\s*m|за\s*м|\/\s*m|pdf|plan|схема/u', $label)) {
                    continue;
                }
                foreach ($columns as $field => $needles) {
                    foreach ($needles as $needle) {
                        if (! str_contains($label, mb_strtolower($needle))) {
                            continue;
                        }
                        $val = match ($field) {
                            'bedrooms', 'bathrooms' => preg_match('/studio/i', $value) ? 0 : (preg_match('/\d+/', $value, $dm) ? (int) $dm[0] : null),   // "3+1 Bed" → 3
                            'floor' => self::floorNumber($value),
                            'price' => Normalizer::price($value),
                            'area_covered', 'area_veranda', 'area_plot' => Normalizer::number(preg_replace('/\s*m\s*2$|m²$/u', '', $value)),
                            'sale_status' => self::unitStatus($value),
                            default => $value,
                        };
                        if ($val !== null && $val !== '') {
                            if ($field === 'area_veranda' && isset($row[$field])) {
                                $row[$field] += $val;            // covered + uncovered veranda
                            } elseif (! isset($row[$field])) {
                                $row[$field] = $val;             // first label wins ("Internal area" before "Total area")
                            }
                        }
                        break 2;
                    }
                }
            }

            $priceText = ! empty($rule['price']) && ($p = Selector::filter($card, $rule['price']))->count() ? $text($p->first()) : '';
            $statusText = ! empty($rule['status']) && ($st = Selector::filter($card, $rule['status']))->count() ? $text($st->first()) : '';
            if ($priceText !== '' && ($price = Normalizer::price($priceText))) {
                $row['price'] = $price;
            }
            $row['sale_status'] = self::unitStatus($statusText . ' ' . (isset($row['price']) ? '' : $priceText));

            $row = array_filter($row, fn ($v) => $v !== null && $v !== '');
            if (count(array_intersect_key($row, array_flip(['bedrooms', 'area_covered', 'price', 'unit']))) >= 2) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Value from the Next.js "flight" data (self.__next_f.push chunks): "vm.price", "vm.about.text", "vm.units" …
     * The first path segment is a JSON key searched in the decoded payload; the rest is a dot path inside it.
     */
    public function rsc(string $path): mixed
    {
        if ($this->rscText === null) {
            preg_match_all('/self\.__next_f\.push\(\[1,"((?:[^"\\\\]|\\\\.)*)"\]\)/s', $this->html, $m);
            $this->rscText = implode('', array_map(fn ($c) => (string) json_decode('"' . $c . '"'), $m[1]));
        }
        [$key, $rest] = array_pad(explode('.', $path, 2), 2, null);
        $pos = strpos($this->rscText, '"' . $key . '":');
        if ($pos === false) {
            return null;
        }
        $start = $pos + strlen($key) + 3;
        $json = self::balancedJson($this->rscText, $start);
        $data = $json === null ? null : json_decode($json, true);
        if ($data === null && $json !== null && $json !== 'null') {
            return null;
        }

        return $rest === null ? $data : data_get($data, $rest);
    }

    /** The JSON value (object/array/string/number) that starts at $start. */
    private static function balancedJson(string $s, int $start): ?string
    {
        $len = strlen($s);
        while ($start < $len && ctype_space($s[$start])) {
            $start++;
        }
        if ($start >= $len) {
            return null;
        }
        $open = $s[$start];
        if ($open !== '{' && $open !== '[') {
            return preg_match('/\G("(?:[^"\\\\]|\\\\.)*"|-?\d+(?:\.\d+)?|true|false|null)/', $s, $m, 0, $start) ? $m[1] : null;
        }
        $depth = 0;
        $inStr = false;
        for ($i = $start; $i < $len; $i++) {
            $c = $s[$i];
            if ($inStr) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === '"') {
                    $inStr = false;
                }
                continue;
            }
            if ($c === '"') {
                $inStr = true;
            } elseif ($c === '{' || $c === '[') {
                $depth++;
            } elseif ($c === '}' || $c === ']') {
                if (--$depth === 0) {
                    return substr($s, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }

    /** CMS placeholders like "⚠ DATA MISSING — add features" / "⚠ DATEN FEHLEN" are not data. */
    public static function isPlaceholder(string $v): bool
    {
        return str_contains($v, '⚠') || preg_match('/DATA MISSING|DATEN FEHLEN|lorem ipsum/i', $v) === 1;
    }

    /**
     * Units from the Next.js data: {"rsc": "vm.units", "fields": {"unit": "name", "bedrooms": "bedrooms", "area_covered": "sqm", "area_plot": "plots"}}
     * @return list<array<string,mixed>>
     */
    private function rscUnits(array $rule): array
    {
        $list = $this->rsc($rule['rsc']);
        if (! is_array($list)) {
            return [];
        }
        $fields = $rule['fields'] ?? ['unit' => 'name', 'bedrooms' => 'bedrooms', 'bathrooms' => 'bathrooms', 'area_covered' => 'sqm', 'area_plot' => 'plot', 'price' => 'price', 'sale_status' => 'status'];
        $rows = [];
        foreach ($list as $u) {
            if (! is_array($u)) {
                continue;
            }
            $row = [];
            foreach ($fields as $field => $key) {
                $v = $u[$key] ?? null;
                if ($v === null || $v === '' || (is_string($v) && self::isPlaceholder($v))) {
                    continue;
                }
                $v = match ($field) {
                    'bedrooms', 'bathrooms' => is_numeric($v) ? (int) $v : (preg_match('/\d+/', (string) $v, $d) ? (int) $d[0] : null),
                    'area_covered', 'area_plot', 'area_veranda' => is_numeric($v) ? (float) $v : Normalizer::number((string) $v),
                    'price' => is_numeric($v) ? (float) $v : Normalizer::price((string) $v),
                    'sale_status' => self::unitStatus((string) $v),
                    default => trim((string) $v),
                };
                if ($v !== null && $v !== '' && $v !== 0 && $v !== 0.0) {
                    $row[$field] = $v;
                }
            }
            if (count(array_intersect_key($row, array_flip(['bedrooms', 'area_covered', 'price', 'unit']))) >= 2) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public static function floorNumber(string $v): ?int
    {
        $v = mb_strtolower($v);
        if (preg_match('/ground|ground floor|^g$|цокол|перв.*этаж|перш/u', $v)) {
            return 0;
        }
        if (preg_match('/basement|подвал|підвал/u', $v)) {
            return -1;
        }
        if (preg_match('/mezz/u', $v)) {
            return 0;
        }

        return preg_match('/-?\d+/', $v, $m) ? (int) $m[0] : null;
    }

    public static function unitStatus(string $v): string
    {
        $v = mb_strtolower($v);

        return match (true) {
            str_contains($v, 'sold') || str_contains($v, 'продан') => 'sold',
            str_contains($v, 'reserv') || str_contains($v, 'брон') || str_contains($v, 'under offer') => 'reserved',
            default => 'available',
        };
    }

    /** Description fallback: the block with the most paragraph text, outside header/footer/nav. */
    private function mainText(Crawler $c): ?string
    {
        $best = null;
        $bestLen = 0;
        foreach ($c->filterXPath('//body//*[p][not(ancestor-or-self::header or ancestor-or-self::footer or ancestor-or-self::nav or ancestor-or-self::form)]') as $node) {
            $html = '';
            $len = 0;
            foreach ($node->childNodes as $child) {
                if ($child->nodeName === 'p' || $child->nodeName === 'ul') {
                    $text = trim($child->textContent);
                    if ($text === '' || preg_match('/cookie|©|all rights reserved/i', $text)) {
                        continue;
                    }
                    $len += mb_strlen($text);
                    $html .= $child->ownerDocument->saveHTML($child);
                }
            }
            if ($len > $bestLen) {
                [$best, $bestLen] = [$html, $len];
            }
        }

        return $bestLen >= 120 ? Normalizer::html(mb_substr($best, 0, 20000)) : null;
    }

    /**
     * Finds photo-gallery images without a configured rule: lightbox links to image files,
     * and <img> inside gallery/slider containers (incl. lazy-load attributes and srcset).
     *
     * @return list<string>
     */
    public function galleryImages(Crawler $c): array
    {
        $isImage = fn (?string $u) => $u && preg_match('#\.(jpe?g|png|webp|avif)(\?|$)#i', $u);
        $out = [];

        // 1. <a href="big.jpg"> — lightboxes (fancybox, photoswipe, lightgallery…) link to the full size
        foreach ($c->filter('a[href]') as $a) {
            $href = $a->getAttribute('href');
            if ($isImage($href)) {
                $out[] = $href;
            }
        }

        // 2. <img> / slides inside anything that looks like a gallery
        $containers = '[class*="gallery"], [class*="Gallery"], [class*="slider"], [class*="swiper"], [class*="carousel"], '
            . '[class*="fotorama"], [class*="lightbox"], [class*="photos"], [class*="slick"], [class*="owl-"], [id*="gallery"], [id*="slider"]';
        try {
            $nodes = $c->filter($containers)->filter('img, [data-src], [data-bg], [data-background], [style*="background"]');
        } catch (\Throwable) {
            $nodes = new Crawler;
        }
        $attrs = ['data-full', 'data-large', 'data-zoom-image', 'data-big', 'data-original', 'data-lazy-src', 'data-src', 'data-lazy', 'data-bg', 'data-background', 'src'];
        foreach ($nodes as $n) {
            $found = null;
            if ($n->hasAttribute('srcset') || $n->hasAttribute('data-srcset')) {
                $found = $this->largestFromSrcset($n->getAttribute('srcset') ?: $n->getAttribute('data-srcset'));
            }
            foreach ($attrs as $a) {
                if ($found) {
                    break;
                }
                $v = $n->getAttribute($a);
                if ($v && ! str_starts_with($v, 'data:')) {
                    $found = $v;
                }
            }
            if (! $found && preg_match('/url\([\'"]?([^\'")]+)/', (string) $n->getAttribute('style'), $m)) {
                $found = $m[1];
            }
            if ($found) {
                $out[] = $found;
            }
        }

        // 3. Last resort: big content images anywhere in <main>/<article> (skip header/footer/nav)
        if (count($out) < 2) {
            foreach ($c->filterXPath('//img[not(ancestor::header or ancestor::footer or ancestor::nav)]') as $img) {
                $src = $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src') ?: $img->getAttribute('src');
                $w = (int) $img->getAttribute('width');
                if ($isImage($src) && ($w === 0 || $w >= 300)) {
                    $out[] = $src;
                }
            }
        }

        // Drop thumbnails like photo-150x150.jpg when the full-size photo.jpg is also there
        $out = array_values(array_unique($out));
        $all = array_flip($out);
        $strip = fn ($u) => preg_replace('/-\d{2,4}x\d{2,4}(?=\.\w+(\?|$))/', '', $u);

        return array_values(array_filter($out, fn ($u) => $strip($u) === $u || ! isset($all[$strip($u)])));
    }

    private function first(Crawler $c, string $selector, ?string $attr = null): ?string
    {
        try {
            $n = $c->filter($selector);
        } catch (\Throwable) {
            return null;
        }
        if (! $n->count()) {
            return null;
        }
        $v = $attr ? $n->first()->attr($attr) : $n->first()->text('', true);
        $v = $v === null ? null : trim($v);

        return $v === '' ? null : $v;
    }

    /**
     * Finds "Label: value" patterns in spec tables/lists: <dt>Bedrooms</dt><dd>3</dd>,
     * <li><span>Bedrooms</span> 3</li>, <tr><th>Bedrooms</th><td>3</td></tr>, "3 Bedrooms".
     */
    public function byLabel(Crawler $c, array $labels): ?string
    {
        $lower = 'abcdefghijklmnopqrstuvwxyzабвгдеёжзийклмнопрстуфхцчшщъыьэюяіїєґ';
        $upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZАБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯІЇЄҐ';
        foreach ($labels as $label) {
            $label = mb_strtolower($label);
            $xp = sprintf("//body//*[not(self::script or self::style or self::option)][not(*[string-length(normalize-space(.))>0]) or self::dt or self::th][contains(translate(normalize-space(.), '%s', '%s'), %s)]", $upper, $lower, $this->xpathLiteral($label));
            try {
                $nodes = $c->filterXPath($xp);
            } catch (\Throwable) {
                continue;
            }
            foreach ($nodes as $node) {
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if (mb_strlen($text) > 80) {
                    continue;
                }
                // "Bedrooms: 3" or "3 Bedrooms" inside one element
                $rest = self::clean(preg_replace('/' . preg_quote($label, '/') . '\w*/iu', '', $text));
                if ($rest !== '' && preg_match('/\d/', $rest)) {
                    return $rest;
                }
                // value in the next sibling element (dd, td, span)
                $sib = $node->nextSibling;
                while ($sib && trim($sib->textContent) === '') {
                    $sib = $sib->nextSibling;
                }
                if ($sib && mb_strlen(trim($sib->textContent)) <= 60) {
                    return trim(preg_replace('/\s+/u', ' ', $sib->textContent));
                }
                // value elsewhere in the parent ("<li><b>Bedrooms</b><i>3</i></li>")
                $parent = $node->parentNode;
                if ($parent) {
                    $ptext = trim(preg_replace('/\s+/u', ' ', $parent->textContent));
                    $rest = self::clean(str_ireplace($text, '', $ptext));
                    if ($rest !== '' && mb_strlen($rest) <= 60) {
                        return $rest;
                    }
                }
            }

            // Label as a bare text node next to the value: <li>Price range: <b>€215k</b></li>
            $xp2 = sprintf("//body//*[not(self::script or self::style or self::option)][text()[contains(translate(normalize-space(.), '%s', '%s'), %s)]]", $upper, $lower, $this->xpathLiteral($label));
            try {
                $nodes = $c->filterXPath($xp2);
            } catch (\Throwable) {
                continue;
            }
            foreach ($nodes as $node) {
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if (mb_strlen($text) > 100) {
                    continue;
                }
                $rest = self::clean(preg_replace('/^.*?' . preg_quote($label, '/') . '\w*/iu', '', $text));
                if ($rest !== '') {
                    return $rest;
                }
            }
        }

        return null;
    }

    /** Multibyte-safe trim of separators around a label value (trim() would cut "€" in half). */
    private static function clean(string $s): string
    {
        return preg_replace('/^[\s\x{a0}:\-–—]+|[\s\x{a0}:\-–—]+$/u', '', $s);
    }

    private function xpathLiteral(string $s): string
    {
        if (! str_contains($s, "'")) {
            return "'{$s}'";
        }

        return 'concat(' . implode(", \"'\", ", array_map(fn ($p) => "'{$p}'", explode("'", $s))) . ')';
    }

    private function largestFromSrcset(?string $srcset): ?string
    {
        if (! $srcset) {
            return null;
        }
        $best = null;
        $bestW = -1;
        foreach (explode(',', $srcset) as $part) {
            $bits = preg_split('/\s+/', trim($part));
            $w = isset($bits[1]) ? (int) $bits[1] : 0;
            if ($w > $bestW) {
                $bestW = $w;
                $best = $bits[0];
            }
        }

        return $best;
    }

    /** @return array{0:float,1:float}|null */
    private function mapCoords(Crawler $c): ?array
    {
        $srcs = array_merge(
            $c->filter('iframe[src*="google"], iframe[data-src*="google"]')->each(fn ($n) => $n->attr('src') ?: $n->attr('data-src')),
            $c->filter('a[href*="maps"]')->each(fn ($n) => $n->attr('href')),
            $c->filter('[data-lat][data-lng], [data-lat][data-lon]')->each(fn ($n) => $n->attr('data-lat') . ',' . ($n->attr('data-lng') ?? $n->attr('data-lon'))),
        );
        foreach ($srcs as $s) {
            $s = urldecode((string) $s);
            if (preg_match('/!2d(-?\d+\.\d+)!3d(-?\d+\.\d+)/', $s, $m)) {      // embed: !2d{lng}!3d{lat}
                return [(float) $m[2], (float) $m[1]];
            }
            if (preg_match('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $s, $m)) {      // place: !3d{lat}!4d{lng}
                return [(float) $m[1], (float) $m[2]];
            }
            if (preg_match('/(?:@|[?&](?:q|ll|center|query|destination)=|\/place\/|^)(-?\d{1,2}\.\d{3,}),\s*(-?\d{1,3}\.\d{3,})/', $s, $m)) {
                return [(float) $m[1], (float) $m[2]];
            }
        }

        return null;
    }

    /** Merges all schema.org objects that look like a listing into one flat array. */
    private function jsonLd(Crawler $c): array
    {
        $want = ['product', 'residence', 'apartment', 'house', 'singlefamilyresidence', 'accommodation', 'realestatelisting', 'offer', 'place', 'apartmentcomplex'];
        $found = [];
        $walk = function ($node) use (&$walk, &$found, $want) {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['@graph'])) {
                $walk($node['@graph']);
            }
            if (array_is_list($node)) {
                foreach ($node as $n) {
                    $walk($n);
                }

                return;
            }
            $types = array_map('strtolower', (array) ($node['@type'] ?? []));
            if (array_intersect($types, $want)) {
                $found[] = $node;
            }
            foreach (['mainEntity', 'itemOffered', 'about'] as $k) {
                if (isset($node[$k])) {
                    $walk($node[$k]);
                }
            }
        };
        foreach ($c->filter('script[type="application/ld+json"]') as $script) {
            $json = json_decode(trim($script->textContent), true);
            $walk($json);
        }
        $merged = [];
        foreach ($found as $f) {
            $merged += $f;
            if (isset($f['offers']) && is_array($f['offers'])) {
                $merged['offers'] = array_is_list($f['offers']) ? ($f['offers'][0] ?? []) : $f['offers'];
            }
        }

        return $merged;
    }
}
