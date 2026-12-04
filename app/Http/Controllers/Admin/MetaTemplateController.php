<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\MetaTemplate;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use App\Support\Meta;
use App\Support\PropertySearch;
use Illuminate\Http\Request;

/** Admin → SEO → Meta tags: edit the title/description templates, with a live example per language. */
class MetaTemplateController extends Controller
{
    private const LOCALES = ['en', 'uk', 'ru'];

    public function index(Request $request)
    {
        $types = config('seo.types');
        $type = array_key_exists($request->query('type'), $types) ? $request->query('type') : array_key_first($types);
        $saved = MetaTemplate::where('page_type', $type)->get()->keyBy('locale');

        $rows = [];
        foreach (self::LOCALES as $l) {
            $rows[$l] = [
                'title' => $saved[$l]->title ?? '',
                'description' => $saved[$l]->description ?? '',
                'default' => config("seo.templates.$type.$l") ?? config("seo.templates.$type.en"),
                'preview' => $this->preview($type, $l),
            ];
        }

        return view('admin.meta.index', [
            'types' => $types, 'type' => $type, 'rows' => $rows,
            'customized' => MetaTemplate::query()->pluck('page_type')->unique()->all(),
        ]);
    }

    public function update(Request $request, string $type)
    {
        abort_unless(array_key_exists($type, config('seo.types')), 404);
        $data = $request->validate([
            'templates' => 'array',
            'templates.*.title' => 'nullable|string|max:300',
            'templates.*.description' => 'nullable|string|max:1000',
        ])['templates'] ?? [];

        foreach (self::LOCALES as $l) {
            $title = trim((string) ($data[$l]['title'] ?? ''));
            $description = trim((string) ($data[$l]['description'] ?? ''));
            $row = MetaTemplate::firstOrNew(['page_type' => $type, 'locale' => $l]);
            if ($title === '' && $description === '') {
                $row->exists && $row->delete();
            } else {
                $row->fill(['title' => $title ?: null, 'description' => $description ?: null])->save();
            }
        }

        return redirect()->route('admin.meta.index', ['type' => $type])->with('ok', 'Meta templates saved.');
    }

    /** Generated meta for a real page of this type, in the given language. */
    private function preview(string $type, string $locale): ?array
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            $market = Country::where('is_active', true)->orderBy('sort')->get()->first(fn ($c) => $c->supports($locale))
                ?? Country::orderBy('sort')->first();
            if (! $market) {
                return null;
            }

            $r = match ($type) {
                'property' => ($p = Property::visible()->where('country_id', $market->id)->with(['city', 'type', 'developer', 'project'])->latest('id')->first())
                    ? ['url' => '/property/' . $p->routeSlug()] + Meta::forProperty($p, $market) : null,
                'project' => ($p = Project::visible()->where('country_id', $market->id)->with(['city', 'type', 'developer'])->latest('id')->first())
                    ? ['url' => '/project/' . $p->routeSlug()] + Meta::forProject($p, $market) : null,
                'developer' => ($d = Developer::where('country_id', $market->id)->where('is_active', true)
                    ->withCount(['properties' => fn ($q) => $q->visible()])->orderByDesc('properties_count')->first())
                    ? $this->developerPreview($d, $market) : null,
                'projects' => ['url' => '/projects'] + Meta::forProjects($market, Project::visible()->where('country_id', $market->id)->count()),
                default => $this->listingPreview($type, $market),
            };
            if ($r) {
                $r['url'] = '/' . $market->code . '/' . ($market->supports($locale) ? $locale : $market->default_locale) . $r['url'];
            }

            return $r;
        } finally {
            app()->setLocale($previous);
        }
    }

    private function developerPreview(Developer $d, Country $market): array
    {
        $q = PropertySearch::query($market, ['developer' => $d->id]);

        return ['url' => '/properties/developers/' . $d->slug]
            + Meta::forDeveloper($d, $market, $q, (clone $q)->count(), $d->projects()->visible()->count());
    }

    private function listingPreview(string $type, Country $market): ?array
    {
        // Pick the type/city combination with the most listings.
        $top = Property::visible()->where('country_id', $market->id)->whereNotNull('property_type_id')->whereNotNull('city_id')
            ->selectRaw('property_type_id, city_id, COUNT(*) as n')->groupBy('property_type_id', 'city_id')->orderByDesc('n')->first();
        $t = in_array($type, ['type', 'type_city']) ? PropertyType::find($top?->property_type_id) : null;
        $c = in_array($type, ['city', 'type_city']) ? City::find($top?->city_id) : null;
        if (($type !== 'properties') && ! $t && ! $c) {
            return null;
        }
        $q = PropertySearch::query($market, array_filter(['type' => $t?->id, 'city' => $c?->id]));
        $url = '/properties' . ($t ? '/' . $t->slugFor() : '') . ($c ? '/' . $c->slugFor() : '');
        if ($type === 'city') {
            $url = '/city/' . $c->slugFor();
        }

        return ['url' => $url] + Meta::forListing($market, $t, $c, $q, (clone $q)->count());
    }
}
