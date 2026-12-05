<?php

namespace App\Http\Controllers\Admin;

use App\Models\Country;
use App\Models\Developer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DeveloperController extends CrudController
{
    protected string $model = Developer::class;
    protected string $route = 'developers';
    protected string $title = 'Developers';
    protected array $searchable = ['name', 'slug', 'website'];

    protected function query(Request $request): Builder
    {
        return Developer::withCount(['properties', 'projects', 'scrapeSources'])->orderBy('name');
    }

    protected function columns(): array
    {
        return [
            'id' => 'ID', 'name' => 'Name', 'slug' => 'Slug',
            'kind' => fn (Developer $d) => $d->isAgency() ? '<span class="tag">agency</span>' : 'developer',
            'website' => fn (Developer $d) => $d->website ? '<a href="' . e($d->website) . '" target="_blank">' . e(parse_url($d->website, PHP_URL_HOST)) . '</a>' : '<span class="muted">—</span>',
            'listings' => fn (Developer $d) => "{$d->properties_count} / {$d->projects_count} proj.",
            'scraper' => fn (Developer $d) => $d->scrape_sources_count ? "<a href=\"" . route('admin.sources.index', ['developer_id' => $d->id]) . "\">{$d->scrape_sources_count} source(s)</a>" : '<a href="' . route('admin.sources.create', ['developer_id' => $d->id]) . '">+ add</a>',
        ];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'name', 'rules' => 'required|string|max:190'],
            ['name' => 'kind', 'type' => 'select', 'label' => 'Kind', 'options' => Developer::KINDS, 'help' => 'Agency = resells other developers\' projects; shown in the "Agencies" section at /properties/agencies/{slug}.'],
            ['name' => 'slug', 'help' => 'URL: /properties/developers/{slug} (agencies: /properties/agencies/{slug}). Keep old slugs to preserve SEO.'],
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => Country::pluck('code', 'id')->all()],
            ['name' => 'website', 'rules' => 'nullable|url'],
            ['name' => 'logo', 'label' => 'Logo URL', 'rules' => 'nullable|url'],
            ['name' => 'email', 'rules' => 'nullable|email'], ['name' => 'phone'],
            ['name' => 'description', 'type' => 'tr_textarea'],
            ['name' => 'sort', 'type' => 'number', 'rules' => 'nullable|integer'],
            ['name' => 'is_active', 'type' => 'checkbox', 'label' => 'Active'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'name');
        $record->sort ??= 0;
    }
}
