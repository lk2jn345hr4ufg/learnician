<?php

namespace App\Scraping;

use App\Models\City;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\ScrapedItem;
use App\Models\ScrapeSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Writes scraped data into catalog records (Property / Project). */
class Applier
{
    private const PROPERTY_STATUSES = ['available', 'reserved', 'sold', 'off_market'];

    /**
     * Approve a pending item: create (or link) the catalog record and publish it.
     * $overrides: city_id, property_type_id, developer_id, project_id, title, publish(bool)
     */
    public function approve(ScrapedItem $item, array $overrides = []): Model
    {
        $source = $item->source;
        $data = $item->data ?? [];
        $locale = $source->defaults['locale'] ?? 'en';
        $isProject = $source->entity === 'project';

        $record = $item->target ?? ($isProject ? new Project : new Property);
        $attrs = $this->map($data, $source, $isProject);

        $title = $overrides['title'] ?? $data['title'] ?? 'Untitled';
        $titleField = $isProject ? 'name' : 'title';
        $record->setTranslation($titleField, $locale, $title);
        if (! empty($data['description'])) {
            $record->setTranslation('description', $locale, $data['description']);
        }

        $record->fill($attrs);
        $record->country_id = $source->country_id;
        $record->developer_id = $overrides['developer_id'] ?? $record->developer_id ?? $source->developer_id;
        $record->city_id = $overrides['city_id'] ?? $record->city_id ?? $this->resolveCity($data, $source);
        $record->property_type_id = $overrides['property_type_id'] ?? $record->property_type_id ?? $this->resolveType($data, $source);
        $record->slug = $record->slug ?: (Str::slug(Str::limit($title, 80, '')) ?: 'listing');
        if (! $isProject) {
            $record->project_id = $overrides['project_id'] ?? $record->project_id ?? $this->resolveProject($data, $source, $record);
        }
        if ($overrides['publish'] ?? true) {
            $record->status = 'published';
            $record->published_at ??= now();
        }
        $record->save();

        $item->target()->associate($record);
        $item->fill(['state' => 'approved', 'pending_changes' => null])->save();

        if ($record instanceof Project && ! empty($data['units'])) {
            $this->syncUnits($record, $data['units'], $item);
        }

        if ($record instanceof Property && $record->project) {
            $record->project->refreshAggregates();
        }

        return $record;
    }

    /** @param array<string, array{old:mixed,new:mixed}> $diff */
    public function applyDiff(Model $record, array $diff, ScrapeSource $source): void
    {
        $locale = $source->defaults['locale'] ?? 'en';
        $isProject = $record instanceof Project;
        $new = array_map(fn ($d) => $d['new'], $diff);
        $units = array_key_exists('units', $new) ? ($new['units'] ?? []) : null;
        unset($new['units']);

        foreach (['title' => $isProject ? 'name' : 'title', 'description' => 'description'] as $field => $column) {
            if (array_key_exists($field, $new) && $new[$field]) {
                $record->setTranslation($column, $locale, $new[$field]);
                unset($new[$field]);
            }
        }
        $attrs = $this->map($new, $source, $isProject);
        // Removed values (null) are ignored — a temporarily missing field must not wipe our data.
        $record->fill(array_filter($attrs, fn ($v) => $v !== null && $v !== []));

        if (isset($new['city']) && ($cityId = $this->resolveCity($new, $source))) {
            $record->city_id = $cityId;
        }
        $record->save();

        if ($record instanceof Property && $record->project) {
            $record->project->refreshAggregates();
        }
        if ($record instanceof Project && $units !== null && ($item = $record->scrapedItem)) {
            $this->syncUnits($record, $units, $item);
        }
    }

    /**
     * Units from a project's units table become Property records linked to the project.
     * Rows are matched between runs by a key (type|floor|beds|baths|unit + occurrence), new rows are
     * created, changed rows updated, and rows that vanished are deleted (URL → 301 to developer).
     */
    public function syncUnits(Project $project, array $units, ScrapedItem $item): void
    {
        $locale = $item->source->defaults['locale'] ?? 'en';
        $projectName = $project->tr('name', $locale) ?? $project->tr('name');
        $seen = [];
        $counts = [];

        foreach ($units as $u) {
            if (preg_match('/shop|office|storage|store|commercial|parking|garage|retail|магаз|офис|офіс|склад/iu', (string) ($u['type'] ?? ''))) {
                continue;   // commercial rows are not residential listings
            }
            $sig = Str::slug(implode('|', [$u['type'] ?? '', $u['floor'] ?? '', $u['bedrooms'] ?? '', $u['bathrooms'] ?? '', $u['unit'] ?? '']));
            $counts[$sig] = ($counts[$sig] ?? 0) + 1;
            $key = mb_substr($sig . '#' . $counts[$sig], 0, 191);
            $seen[] = $key;

            $p = Property::where('scraped_item_id', $item->id)->where('unit_key', $key)->first() ?? new Property;
            $title = $this->unitTitle($projectName, $u);
            $p->setTranslation('title', $locale, $title);
            if (! $p->exists && $project->description) {
                $p->description = $project->description;
            }
            $typeId = $this->resolveType(['type' => $u['type'] ?? null, 'title' => $title], $item->source) ?? $project->property_type_id;
            $p->fill([
                'country_id' => $project->country_id, 'developer_id' => $project->developer_id, 'city_id' => $project->city_id,
                'project_id' => $project->id, 'property_type_id' => $typeId,
                'price' => $u['price'] ?? null, 'currency' => $project->currency ?? 'EUR',
                'bedrooms' => $u['bedrooms'] ?? (preg_match('/studio/i', (string) ($u['type'] ?? '')) ? 0 : null),
                'bathrooms' => $u['bathrooms'] ?? null, 'floor' => $u['floor'] ?? null,
                'area_covered' => $u['area_covered'] ?? null, 'area_veranda' => $u['area_veranda'] ?? null, 'area_plot' => $u['area_plot'] ?? null,
                'sale_status' => $u['sale_status'] ?? 'available',
                'images' => array_slice($project->images ?? [], 0, 12),
                'address' => $project->address, 'lat' => $project->lat, 'lng' => $project->lng,
                'construction_status' => $project->construction_status, 'completion_date' => $project->completion_date,
                'source_url' => $item->url, 'scraped_item_id' => $item->id, 'unit_key' => $key,
                'status' => $project->status,
            ]);
            $p->slug = $p->slug ?: (Str::slug(Str::limit($title, 80, '')) ?: 'unit');
            if ($p->status === 'published') {
                $p->published_at ??= now();
            }
            $p->save();
        }

        foreach (Property::where('scraped_item_id', $item->id)->whereNotIn('unit_key', $seen ?: ['-'])->get() as $gone) {
            $gone->deleteReason = 'gone_from_source';
            $gone->delete();
        }

        $project->refreshAggregates();
        if ($project->sale_status !== 'off_market') {
            $left = Property::where('project_id', $project->id)->whereIn('sale_status', ['available', 'reserved'])->exists();
            $project->forceFill(['sale_status' => $left || ! $seen ? 'on_sale' : 'sold_out'])->save();
        }
    }

    private function unitTitle(string $project, array $u): string
    {
        $type = trim((string) ($u['type'] ?? ''));
        $parts = [];
        if (! empty($u['unit'])) {
            $parts[] = trim(($type ?: 'Unit') . ' ' . $u['unit']);
        } else {
            $parts[] = $type ?: 'Unit';
            if (! empty($u['bedrooms'])) {
                $parts[] = $u['bedrooms'] . '-bed';
            }
            if (isset($u['floor'])) {
                $parts[] = match ((int) $u['floor']) {
                    0 => 'ground floor', -1 => 'basement',
                    default => $u['floor'] . (in_array($u['floor'] % 10, [1, 2, 3]) && ! in_array($u['floor'] % 100, [11, 12, 13]) ? ['', 'st', 'nd', 'rd'][$u['floor'] % 10] : 'th') . ' floor',
                };
            }
        }

        return $project . ' — ' . implode(', ', $parts);
    }

    /**
     * The listing disappeared from the developer site: delete it here. Its old URLs 301-redirect to the
     * developer page (see DeletedListing). The scraped data is kept, so it can be re-approved if it returns.
     */
    public function removeGone(Model $record): void
    {
        $project = $record instanceof Property ? $record->project : null;
        if ($record instanceof Project) {
            foreach (Property::where('project_id', $record->id)->whereNotNull('unit_key')->get() as $unit) {
                $unit->deleteReason = 'gone_from_source';
                $unit->delete();
            }
        }
        $record->deleteReason = 'gone_from_source';
        $record->delete();
        $project?->refreshAggregates();
    }

    public function markOffMarket(Model $record): void
    {
        if ($record->sale_status !== 'off_market') {
            $record->forceFill(['sale_status' => 'off_market', 'off_market_at' => now()])->save();
        }
        if ($record instanceof Property && $record->project) {
            $record->project->refreshAggregates();
        }
    }

    public function restore(Model $record): void
    {
        if ($record->sale_status === 'off_market') {
            $record->forceFill([
                'sale_status' => $record instanceof Project ? 'on_sale' : 'available',
                'off_market_at' => null,
            ])->save();
        }
    }

    /** Scraped field names → model columns. */
    private function map(array $data, ScrapeSource $source, bool $isProject): array
    {
        $out = [];
        foreach (['address', 'lat', 'lng', 'currency', 'construction_status', 'completion_date', 'distance_to_sea', 'images', 'source_url'] as $f) {
            if (array_key_exists($f, $data)) {
                $out[$f] = $data[$f];
            }
        }
        if (array_key_exists('construction_status', $out)) {
            $out['construction_status'] = self::constructionStatus($out['construction_status']);
        }
        foreach (['address' => 255, 'source_url' => 1024] as $f => $max) {
            if (isset($out[$f]) && is_string($out[$f])) {
                $out[$f] = mb_substr($out[$f], 0, $max);
            }
        }
        if (array_key_exists('sale_status', $data)) {
            $out['sale_status'] = $this->saleStatus($data['sale_status'], $isProject);
        }
        if ($isProject) {
            if (array_key_exists('price', $data)) {
                $out['price_from'] = $data['price'];
            }
            if (array_key_exists('features', $data)) {
                $out['amenities'] = $data['features'];
            }
            if (array_key_exists('bedrooms', $data)) {
                $out['bedrooms_min'] = $data['bedrooms'];
            }
            if (array_key_exists('bedrooms_max', $data)) {
                $out['bedrooms_max'] = $data['bedrooms_max'];
            } elseif (array_key_exists('bedrooms', $data)) {
                $out['bedrooms_max'] = $data['bedrooms'];
            }
            foreach (['area_plot', 'units_total'] as $f) {
                if (array_key_exists($f, $data)) {
                    $out[$f] = $data[$f];
                }
            }
        } else {
            foreach (['price', 'bedrooms', 'bathrooms', 'area_covered', 'area_veranda', 'area_plot', 'floor', 'features'] as $f) {
                if (array_key_exists($f, $data)) {
                    $out[$f] = $data[$f];
                }
            }
        }
        if (array_key_exists('nearby', $data)) {
            $out['nearby'] = self::nearby((array) $data['nearby']) ?: null;
        }
        if (isset($out['currency'])) {
            $out['currency'] = strtoupper(substr(str_replace('€', 'EUR', (string) $out['currency']), 0, 3));
        }

        return $out;
    }

    /**
     * ["Airport", "10 km", "Hospital", "7 km", "Bus station 50 m"] → [{"name":"Airport","distance":"10 km"}, …]
     * Works for label/value pairs in separate elements and for "Name: 10 km" in one string.
     */
    public static function nearby(array $items): array
    {
        // "10 km", "8 min", "2 min walk", "5 min drive"
        $dist = '/^(\d+(?:[.,]\d+)?)\s*(km|m|min|mins|minutes|км|м|мин)\.?(?:\s+(?:walk|drive|by car|on foot|пешком|на авто))?$/iu';
        $out = [];
        $name = null;
        foreach ($items as $raw) {
            $t = trim(preg_replace('/\s+/u', ' ', (string) $raw));
            if ($t === '') {
                continue;
            }
            if (preg_match('/^(.+?)[\s:–-]+(\d+(?:[.,]\d+)?\s*(?:km|m|min|mins|minutes|км|м|мин)\.?(?:\s+(?:walk|drive|by car|on foot))?)$/iu', $t, $m) && ! preg_match($dist, $t)) {
                $out[] = ['name' => trim($m[1], ' :'), 'distance' => $m[2]];
                $name = null;
            } elseif (preg_match($dist, $t)) {
                if ($name !== null) {
                    $out[] = ['name' => $name, 'distance' => $t];
                    $name = null;
                }
            } elseif (mb_strlen($t) <= 40) {
                $name = trim($t, ' :');
            }
        }

        return array_slice($out, 0, 20);
    }

    /** Free text from the site → planned | in_progress | completed | null */
    public static function constructionStatus(mixed $s): ?string
    {
        $s = mb_strtolower(trim((string) $s));
        if ($s === '' || mb_strlen($s) > 60) {
            return null;
        }

        return match (true) {
            in_array($s, ['planned', 'in_progress', 'completed'], true) => $s,
            (bool) preg_match('/under construction|in progress|construction|строит|будує|будів/u', $s) => 'in_progress',
            (bool) preg_match('/complet|ready|resale|key|сдан|готов|здан/u', $s) => 'completed',
            (bool) preg_match('/off[- ]?plan|plan|launch|study|design|permit|licen|котлован|проект|проєкт/u', $s) => 'planned',
            default => null,
        };
    }

    private function saleStatus(?string $s, bool $isProject): string
    {
        $s = strtolower((string) $s);
        $s = match (true) {
            str_contains($s, 'sold') || str_contains($s, 'продан') => 'sold',
            str_contains($s, 'reserv') || str_contains($s, 'бронь') || str_contains($s, 'резерв') => 'reserved',
            $s === 'off_market' => 'off_market',
            default => 'available',
        };
        if ($isProject) {
            return ['sold' => 'sold_out', 'off_market' => 'off_market'][$s] ?? 'on_sale';
        }

        return in_array($s, self::PROPERTY_STATUSES, true) ? $s : 'available';
    }

    public function resolveCity(array $data, ScrapeSource $source): ?int
    {
        $haystacks = array_values(array_filter(array_map(fn ($v) => mb_strtolower(trim((string) $v)), [$data['city'] ?? null, $data['address'] ?? null, $data['title'] ?? null])));
        if ($haystacks) {
            $cities = City::where('country_id', $source->country_id)->get();
            // City field / address first, then the title. Longer names first so "Paphos" doesn't eat "Kato Paphos" etc.
            $candidates = [];
            foreach ($cities as $city) {
                foreach (array_merge(array_values($city->name ?? []), $city->aliases ?? []) as $name) {
                    if ($name && mb_strlen($name) > 2) {
                        $candidates[] = [mb_strtolower($name), $city->id];
                    }
                }
            }
            usort($candidates, fn ($a, $b) => mb_strlen($b[0]) <=> mb_strlen($a[0]));
            // The city field decides first (a district like "Pegeia" beats "Paphos" in the address), then address, then title.
            // Within one text the name mentioned FIRST wins ("Tala, Pafos" → Tala), longer names on a tie.
            foreach ($haystacks as $haystack) {
                $best = null;
                foreach ($candidates as [$name, $id]) {
                    if (preg_match('/(^|[^\pL])' . preg_quote($name, '/') . '([^\pL]|$)/u', $haystack, $m, PREG_OFFSET_CAPTURE)) {
                        $pos = $m[0][1] + strlen($m[1][0]);
                        if ($best === null || $pos < $best[0]) {
                            $best = [$pos, $id];
                        }
                    }
                }
                if ($best) {
                    return $best[1];
                }
            }
        }

        return $source->defaults['city_id'] ?? null;
    }

    public function resolveType(array $data, ScrapeSource $source): ?int
    {
        $haystack = mb_strtolower(implode(' ', array_filter([$data['type'] ?? null, $data['title'] ?? null, $data['source_url'] ?? null])));
        foreach (PropertyType::orderBy('sort')->get() as $type) {
            foreach (array_merge(array_values($type->name ?? []), $type->aliases ?? []) as $alias) {
                if ($alias && mb_stripos($haystack, mb_strtolower($alias)) !== false) {
                    return $type->id;
                }
            }
        }

        return $source->defaults['property_type_id'] ?? null;
    }

    private function resolveProject(array $data, ScrapeSource $source, Property $property): ?int
    {
        if (! empty($source->defaults['project_id'])) {
            return $source->defaults['project_id'];
        }
        $name = trim((string) ($data['project'] ?? ''));
        if ($name === '') {
            return null;
        }
        $developerId = $property->developer_id ?? $source->developer_id;
        $project = Project::where('developer_id', $developerId)->get()
            ->first(fn (Project $p) => collect($p->name ?? [])->contains(fn ($n) => mb_strtolower($n) === mb_strtolower($name)));

        if (! $project) {
            $project = new Project;
            $project->setTranslation('name', $source->defaults['locale'] ?? 'en', $name);
            $project->fill([
                'country_id' => $source->country_id, 'developer_id' => $developerId,
                'city_id' => $property->city_id, 'property_type_id' => $property->property_type_id,
                'slug' => Str::slug($name) ?: 'project', 'status' => 'published', 'published_at' => now(),
                'images' => array_slice($data['images'] ?? [], 0, 1), 'address' => $data['address'] ?? null,
            ])->save();
        }

        return $project->id;
    }
}
