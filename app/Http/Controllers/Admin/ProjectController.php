<?php

namespace App\Http\Controllers\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Project;
use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ProjectController extends CrudController
{
    protected string $model = Project::class;
    protected string $route = 'projects';
    protected string $title = 'Projects';
    protected array $searchable = ['name', 'slug'];

    protected function query(Request $request): Builder
    {
        return Project::with(['city', 'developer', 'country'])->withCount('properties')
            ->when($request->get('sale_status'), fn ($q, $s) => $q->where('sale_status', $s))
            ->when($request->integer('developer_id'), fn ($q, $d) => $q->where('developer_id', $d))
            ->latest('id');
    }

    protected function filters(): array
    {
        return [
            'sale_status' => ['' => 'Any sale status', 'on_sale' => 'On sale', 'sold_out' => 'Sold out', 'off_market' => 'Off market'],
            'developer_id' => ['' => 'Any developer'] + Developer::orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    protected function columns(): array
    {
        return [
            'id' => 'ID',
            'name' => fn (Project $p) => e($p->tr('name')),
            'developer' => fn (Project $p) => e($p->developer?->name),
            'city' => fn (Project $p) => e($p->city?->tr('name')),
            'units' => fn (Project $p) => $p->properties_count,
            'price' => fn (Project $p) => money($p->price_from, $p->currency),
            'on site' => fn (Project $p) => $p->status === 'published' && $p->country
                ? '<a href="' . e(url("{$p->country->code}/{$p->country->default_locale}/project/{$p->routeSlug()}")) . '" target="_blank" class="font-semibold text-sea-700 whitespace-nowrap">View ↗</a>'
                : '<span class="muted">not published</span>',
            'status' => fn (Project $p) => "<span class=\"tag tag-{$p->status}\">{$p->status}</span> <span class=\"tag tag-{$p->sale_status}\">{$p->sale_status}</span>",
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'type' => 'tr', 'label' => 'Name', 'rules' => 'required|array'],
            ['name' => 'slug'],
            ['name' => 'status', 'type' => 'select', 'options' => ['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'], 'rules' => 'required'],
            ['name' => 'sale_status', 'type' => 'select', 'options' => ['on_sale' => 'On sale', 'sold_out' => 'Sold out', 'off_market' => 'Off market'], 'rules' => 'required'],
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => Country::pluck('code', 'id')->all(), 'rules' => 'required'],
            ['name' => 'developer_id', 'type' => 'select', 'label' => 'Developer', 'options' => ['' => '—'] + Developer::orderBy('name')->pluck('name', 'id')->all()],
            ['name' => 'city_id', 'type' => 'select', 'label' => 'City', 'options' => ['' => '—'] + City::orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->tr('name', 'en')])->all()],
            ['name' => 'property_type_id', 'type' => 'select', 'label' => 'Main type', 'options' => ['' => '—'] + PropertyType::orderBy('sort')->get()->mapWithKeys(fn ($t) => [$t->id => $t->tr('name', 'en')])->all()],
            ['name' => 'price_from', 'type' => 'number', 'rules' => 'nullable|numeric'],
            ['name' => 'price_to', 'type' => 'number', 'rules' => 'nullable|numeric'],
            ['name' => 'currency', 'rules' => 'required|size:3'],
            ['name' => 'construction_status', 'type' => 'select', 'options' => ['' => '—', 'planned' => 'Planned', 'in_progress' => 'Under construction', 'completed' => 'Completed']],
            ['name' => 'completion_date', 'type' => 'date', 'rules' => 'nullable|date'],
            ['name' => 'distance_to_sea', 'type' => 'number', 'label' => 'To the sea, m'],
            ['name' => 'units_total', 'type' => 'number', 'label' => 'Number of units', 'rules' => 'nullable|integer|min:0'],
            ['name' => 'area_plot', 'type' => 'number', 'label' => 'Plot, m²', 'rules' => 'nullable|numeric'],
            ['name' => 'bedrooms_min', 'type' => 'number', 'label' => 'Bedrooms from', 'rules' => 'nullable|integer|min:0'],
            ['name' => 'bedrooms_max', 'type' => 'number', 'label' => 'Bedrooms to', 'rules' => 'nullable|integer|min:0'],
            ['name' => 'address'], ['name' => 'lat', 'type' => 'number'], ['name' => 'lng', 'type' => 'number'],
            ['name' => 'map_url', 'label' => 'Google Maps link', 'rules' => 'nullable|url'],
            ['name' => 'images', 'type' => 'lines', 'label' => 'Images (one URL per line)'],
            ['name' => 'amenities', 'type' => 'lines', 'label' => 'Amenities (one per line)'],
            ['name' => 'nearby', 'type' => 'json', 'label' => 'Distances (JSON: [{"name":"Airport","distance":"10 km"}])', 'rows' => 5],
            ['name' => 'description', 'type' => 'tr_textarea'],
            ['name' => 'source_url', 'label' => 'Developer page URL', 'rules' => 'nullable|url|max:1024'],
            ['name' => 'is_featured', 'type' => 'checkbox', 'label' => 'Featured'],
            ['name' => 'description_ai', 'type' => 'tr_textarea', 'label' => 'AI description (shown on the site instead of the original)', 'help' => 'Written by Gemini from the original above (AI → Rewrite). Edit freely, then tick "Locked" so it is never overwritten.'],
            ['name' => 'ai_locked', 'type' => 'checkbox', 'label' => 'Locked: keep this AI description even if the original changes'],
            ['name' => 'meta_title', 'type' => 'tr', 'label' => 'SEO: meta title (optional)', 'help' => 'Empty = generated from the template in SEO → Meta tags. Placeholders like {price_from} work here too.'],
            ['name' => 'meta_description', 'type' => 'tr_textarea', 'label' => 'SEO: meta description (optional)'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'name');
        if ($record->status === 'published') {
            $record->published_at ??= now();
        }
    }
}
