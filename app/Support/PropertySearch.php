<?php

namespace App\Support;

use App\Models\Country;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PropertySearch
{
    public const PER_PAGE = 24;

    /** @return array<string,mixed> clean filter values */
    public static function filters(Request $request): array
    {
        return array_filter([
            'type' => $request->integer('type') ?: null,
            'city' => $request->integer('city') ?: null,
            'developer' => $request->integer('developer') ?: null,
            'project' => $request->integer('project') ?: null,
            'price_min' => $request->integer('price_min') ?: null,
            'price_max' => $request->integer('price_max') ?: null,
            'beds' => $request->integer('beds') ?: null,
            'sort' => in_array($request->get('sort'), ['price_asc', 'price_desc', 'newest'], true) ? $request->get('sort') : null,
        ], fn ($v) => $v !== null);
    }

    public static function query(Country $country, array $f): Builder
    {
        $q = Property::query()->visible()->where('sale_status', '!=', 'sold')->where('country_id', $country->id)
            ->with(['city', 'type', 'developer']);

        isset($f['type']) && $q->where('property_type_id', $f['type']);
        isset($f['city']) && $q->where('city_id', $f['city']);
        isset($f['developer']) && $q->where('developer_id', $f['developer']);
        isset($f['project']) && $q->where('project_id', $f['project']);
        isset($f['price_min']) && $q->where('price', '>=', $f['price_min']);
        isset($f['price_max']) && $q->where('price', '<=', $f['price_max']);
        if (isset($f['beds'])) {
            $f['beds'] >= 4 ? $q->where('bedrooms', '>=', 4) : $q->where('bedrooms', $f['beds']);
        }

        match ($f['sort'] ?? 'newest') {
            'price_asc' => $q->orderByRaw('price IS NULL')->orderBy('price'),
            'price_desc' => $q->orderByDesc('price'),
            default => $q->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id'),
        };

        return $q;
    }
}
