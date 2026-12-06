<?php

namespace App\Http\Controllers\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PropertyController extends CrudController
{
    protected string $model = Property::class;
    protected string $route = 'properties';
    protected string $title = 'Properties';
    protected array $searchable = ['title', 'slug', 'source_url'];

    protected function query(Request $request): Builder
    {
        return Property::with(['city', 'developer', 'scrapedItem', 'country'])
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->get('sale_status'), fn ($q, $s) => $q->where('sale_status', $s))
            ->when($request->integer('developer_id'), fn ($q, $d) => $q->where('developer_id', $d))
            ->latest('id');
    }

    protected function filters(): array
    {
        return [
            'status' => ['' => 'Any status', 'draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'],
            'sale_status' => ['' => 'Any sale status', 'available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold', 'off_market' => 'Off market'],
            'developer_id' => ['' => 'Any developer'] + Developer::orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    protected function columns(): array
    {
        return [
            'id' => 'ID',
            'title' => fn (Property $p) => e($p->tr('title')) . ($p->scrapedItem ? ' <span class="tag">scraped</span>' : ''),
            'developer' => fn (Property $p) => e($p->developer?->name),
            'city' => fn (Property $p) => e($p->city?->tr('name')),
            'price' => fn (Property $p) => money($p->price, $p->currency),
            'on site' => fn (Property $p) => $p->status === 'published' && $p->country
                ? '<a href="' . e(url("{$p->country->code}/{$p->country->default_locale}/property/{$p->routeSlug()}")) . '" target="_blank" class="font-semibold text-sea-700 whitespace-nowrap">View ↗</a>'
                : '<span class="muted">not published</span>',
            'status' => fn (Property $p) => "<span class=\"tag tag-{$p->status}\">{$p->status}</span> <span class=\"tag tag-{$p->sale_status}\">{$p->sale_status}</span>",
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'title', 'type' => 'tr', 'label' => 'Title', 'rules' => 'required|array'],
            ['name' => 'slug', 'label' => 'Slug (URL)', 'help' => 'Leave empty to generate. URL: /property/{id}-{slug}'],
            ['name' => 'status', 'type' => 'select', 'options' => ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'], 'rules' => 'required'],
            ['name' => 'sale_status', 'type' => 'select', 'options' => ['available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold', 'off_market' => 'Off market'], 'rules' => 'required'],
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => Country::pluck('code', 'id')->all(), 'rules' => 'required'],
            ['name' => 'developer_id', 'type' => 'select', 'label' => 'Developer', 'options' => ['' => '—'] + Developer::orderBy('name')->pluck('name', 'id')->all()],
            ['name' => 'project_id', 'type' => 'select', 'label' => 'Project', 'options' => ['' => '—'] + Project::all()->mapWithKeys(fn ($p) => [$p->id => $p->tr('name')])->all()],
            ['name' => 'city_id', 'type' => 'select', 'label' => 'City', 'options' => ['' => '—'] + City::orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->tr('name', 'en')])->all()],
            ['name' => 'property_type_id', 'type' => 'select', 'label' => 'Type', 'options' => ['' => '—'] + PropertyType::orderBy('sort')->get()->mapWithKeys(fn ($t) => [$t->id => $t->tr('name', 'en')])->all()],
            ['name' => 'price', 'type' => 'number', 'rules' => 'nullable|numeric|min:0'],
            ['name' => 'currency', 'rules' => 'required|size:3'],
            ['name' => 'vat_rate', 'type' => 'number', 'label' => 'VAT %', 'rules' => 'nullable|numeric'],
            ['name' => 'bedrooms', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
            ['name' => 'bathrooms', 'type' => 'number', 'rules' => 'nullable|integer|min:0'],
            ['name' => 'area_covered', 'type' => 'number', 'label' => 'Covered area m²', 'rules' => 'nullable|numeric'],
            ['name' => 'area_veranda', 'type' => 'number', 'label' => 'Verandas m²', 'rules' => 'nullable|numeric'],
            ['name' => 'area_plot', 'type' => 'number', 'label' => 'Plot m²', 'rules' => 'nullable|numeric'],
            ['name' => 'floor', 'type' => 'number', 'rules' => 'nullable|integer'],
            ['name' => 'distance_to_sea', 'type' => 'number', 'label' => 'To the sea, m', 'rules' => 'nullable|integer'],
            ['name' => 'construction_status', 'type' => 'select', 'options' => ['' => '—', 'planned' => 'Planned', 'in_progress' => 'Under construction', 'completed' => 'Completed']],
            ['name' => 'completion_date', 'type' => 'date', 'rules' => 'nullable|date'],
            ['name' => 'address'],
            ['name' => 'lat', 'type' => 'number', 'rules' => 'nullable|numeric'],
            ['name' => 'lng', 'type' => 'number', 'rules' => 'nullable|numeric'],
            ['name' => 'map_url', 'label' => 'Google Maps link', 'rules' => 'nullable|url'],
            ['name' => 'images', 'type' => 'lines', 'label' => 'Images (one URL per line)'],
            ['name' => 'features', 'type' => 'lines', 'label' => 'Features (one per line)'],
            ['name' => 'description', 'type' => 'tr_textarea', 'label' => 'Description (HTML allowed)'],
            ['name' => 'source_url', 'label' => 'Developer page URL', 'rules' => 'nullable|url|max:1024'],
            ['name' => 'is_featured', 'type' => 'checkbox', 'label' => 'Featured'],
            ['name' => 'description_ai', 'type' => 'tr_textarea', 'label' => 'AI description (shown on the site instead of the original)', 'help' => 'Written by Gemini from the original above (AI → Rewrite). Edit freely, then tick "Locked" so it is never overwritten.'],
            ['name' => 'ai_locked', 'type' => 'checkbox', 'label' => 'Locked: keep this AI description even if the original changes'],
            ['name' => 'meta_title', 'type' => 'tr', 'label' => 'SEO: meta title (optional)', 'help' => 'Empty = generated from the template in SEO → Meta tags. Placeholders like {price} work here too.'],
            ['name' => 'meta_description', 'type' => 'tr_textarea', 'label' => 'SEO: meta description (optional)'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'title');
        if ($record->status === 'published') {
            $record->published_at ??= now();
        }
        if ($record->sale_status === 'off_market') {
            $record->off_market_at ??= now();
        } else {
            $record->off_market_at = null;
        }
    }

    protected function afterSave(Request $request, Model $record): void
    {
        $record->project?->refreshAggregates();
    }
}
