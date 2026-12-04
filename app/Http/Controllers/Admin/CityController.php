<?php

namespace App\Http\Controllers\Admin;

use App\Models\City;
use App\Models\Country;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class CityController extends CrudController
{
    protected string $model = City::class;
    protected string $route = 'cities';
    protected string $title = 'Cities';

    protected function query(Request $request): Builder
    {
        return City::with('country')->withCount('properties')->orderBy('country_id')->orderBy('sort');
    }

    protected function columns(): array
    {
        return [
            'id' => 'ID',
            'name' => fn (City $c) => e(implode(' / ', array_filter($c->name ?? []))),
            'slug' => fn (City $c) => e(implode(' / ', array_filter($c->slug ?? []))),
            'market' => fn (City $c) => e($c->country->code),
            'properties' => fn (City $c) => $c->properties_count,
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => Country::pluck('code', 'id')->all(), 'rules' => 'required'],
            ['name' => 'name', 'type' => 'tr', 'rules' => 'required|array'],
            ['name' => 'slug', 'type' => 'tr', 'label' => 'Slug per language', 'rules' => 'required|array', 'help' => 'Old site used e.g. paphos-en / pafos-ukr / paphos — keep them.'],
            ['name' => 'aliases', 'type' => 'lines', 'label' => 'Aliases for the scraper (one per line)', 'help' => 'Words on developer sites that mean this city: "Kato Paphos", "Pafos"…'],
            ['name' => 'name_in', 'type' => 'tr', 'label' => '"In the city" form for meta tags', 'help' => 'e.g. in Paphos / у Пафосі / в Пафосе. Used as {city_in}; empty = "in" + name.'],
            ['name' => 'seo_text', 'type' => 'tr_textarea', 'label' => 'SEO text on the city page'],
            ['name' => 'lat', 'type' => 'number'], ['name' => 'lng', 'type' => 'number'],
            ['name' => 'sort', 'type' => 'number'],
            ['name' => 'is_active', 'type' => 'checkbox', 'label' => 'Active'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $record->sort ??= 0;
    }
}
