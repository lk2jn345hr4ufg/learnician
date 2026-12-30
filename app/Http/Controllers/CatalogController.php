<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Property;
use App\Models\PropertyType;
use App\Support\Meta;
use App\Support\PropertySearch;
use App\Support\PurchaseCosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

class CatalogController extends Controller
{
    /** Offices, shops etc. sold inside residential projects: not shown on the home page. */
    private const COMMERCIAL_WORDS = ['Office', 'Shop', 'Retail', 'Commercial', 'Warehouse', 'Showroom'];

    /** "/" shows the default market home (as the old site did). */
    public function root(Request $request)
    {
        $market = Country::where('is_active', true)->orderBy('sort')->firstOrFail();
        app()->setLocale($market->default_locale);
        URL::defaults(['country' => $market->code, 'locale' => $market->default_locale]);
        View::share('market', $market);
        $request->attributes->set('market', $market);

        return $this->home($request);
    }

    public function home(Request $request)
    {
        $market = $request->attributes->get('market');
        // Home page: priced, available homes first (reserved and price-on-request after them).
        $latest = PropertySearch::query($market, [])->reorder()
            ->where(fn ($q) => collect(self::COMMERCIAL_WORDS)->each(fn ($w) => $q->where('properties.title', 'not like', "%{$w}%")))
            ->orderByRaw('CASE WHEN price IS NULL OR price <= 0 THEN 1 ELSE 0 END')
            ->orderByRaw("CASE WHEN sale_status = 'available' THEN 0 ELSE 1 END")
            ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
            ->limit(12)->get();
        $cities = City::where('country_id', $market->id)->where('is_active', true)
            ->withCount(['properties' => fn ($q) => $q->available()])->orderBy('sort')->get()
            ->filter(fn ($c) => $c->properties_count > 0);
        $developers = Developer::where('country_id', $market->id)->where('is_active', true)->developers()
            ->withCount(['properties' => fn ($q) => $q->available()])->orderByDesc('properties_count')->limit(12)->get();

        return view('catalog.home', compact('latest', 'cities', 'developers') + $this->filterOptions($market));
    }

    public function index(Request $request, ?string $type = null, ?string $city = null)
    {
        $market = $request->attributes->get('market');
        $typeModel = $type ? PropertyType::whereSlug($type, app()->getLocale())->first() : null;
        $cityModel = $city ? City::where('country_id', $market->id)->whereSlug($city, app()->getLocale())->first() : null;
        abort_if(($type && ! $typeModel) || ($city && ! $cityModel), 404);

        $filters = PropertySearch::filters($request);
        $typeModel && $filters['type'] = $typeModel->id;
        $cityModel && $filters['city'] = $cityModel->id;

        $query = PropertySearch::query($market, $filters);
        $properties = (clone $query)->paginate(PropertySearch::PER_PAGE)->withQueryString();

        return view('catalog.index', [
            'properties' => $properties, 'filters' => $filters,
            'currentType' => $typeModel, 'currentCity' => $cityModel,
            'combos' => $this->typeCityLinks($market, $typeModel, $cityModel),
            'meta' => Meta::forListing($market, $typeModel, $cityModel, $query, $properties->total(), $properties->currentPage()),
        ] + $this->filterOptions($market));
    }

    public function city(Request $request, string $city)
    {
        $market = $request->attributes->get('market');
        $cityModel = City::where('country_id', $market->id)->whereSlug($city, app()->getLocale())->firstOrFail();
        $filters = PropertySearch::filters($request) + ['city' => $cityModel->id];
        $query = PropertySearch::query($market, $filters);
        $properties = (clone $query)->paginate(PropertySearch::PER_PAGE)->withQueryString();

        return view('catalog.index', [
            'properties' => $properties, 'filters' => $filters, 'currentType' => null, 'currentCity' => $cityModel,
            'combos' => $this->typeCityLinks($market, null, $cityModel),
            'meta' => Meta::forListing($market, null, $cityModel, $query, $properties->total(), $properties->currentPage()),
        ] + $this->filterOptions($market));
    }

    public function show(Request $request, string $property)
    {
        $market = $request->attributes->get('market');
        $id = (int) $property;
        $model = Property::with(['city', 'type', 'developer', 'project'])->where('country_id', $market->id)->find($id);
        if (! $model) {
            $gone = \App\Models\DeletedListing::where('type', 'property')->where('listing_id', $id)->first();
            abort_unless($gone, 404);

            return redirect()->to($gone->redirectUrl(), 301);
        }
        abort_if($model->status !== 'published', 404);

        if ($property !== $model->routeSlug()) {
            return redirect()->route('property', $model->routeSlug(), 301);
        }

        // 3 other listings by the same developer: other projects first, then same city, then newest.
        $fromDeveloper = collect();
        if ($model->developer_id) {
            $fromDeveloper = PropertySearch::query($market, ['developer' => $model->developer_id])
                ->where('id', '!=', $model->id)
                ->reorder()
                ->when($model->project_id, fn ($q) => $q->orderByRaw('CASE WHEN project_id = ? THEN 1 ELSE 0 END', [$model->project_id]))
                ->when($model->city_id, fn ($q) => $q->orderByRaw('CASE WHEN city_id = ? THEN 0 ELSE 1 END', [$model->city_id]))
                ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
                ->limit(3)->get();
        }

        $similar = PropertySearch::query($market, array_filter([
            'type' => $model->property_type_id, 'city' => $model->city_id,
        ]))->where('id', '!=', $model->id)->whereNotIn('id', $fromDeveloper->pluck('id'))->limit(4)->get();

        $costs = $market->code === 'cyprus' ? PurchaseCosts::forCyprus($model) : [];

        return view('catalog.show', ['property' => $model, 'similar' => $similar, 'fromDeveloper' => $fromDeveloper, 'costs' => $costs, 'meta' => Meta::forProperty($model, $market)]);
    }

    /**
     * Links to "type + city" pages that actually have listings, grouped by type:
     * [['type' => PropertyType, 'url' => …, 'count' => n, 'cities' => [['city' => City, 'url' => …, 'count' => n], …]], …]
     * On a type page only that type is listed; on a city page only that city's types.
     */
    private function typeCityLinks(Country $market, ?PropertyType $type, ?City $city): array
    {
        $rows = Property::visible()->where('sale_status', '!=', 'sold')->where('country_id', $market->id)
            ->whereNotNull('property_type_id')->whereNotNull('city_id')
            ->when($type, fn ($q) => $q->where('property_type_id', $type->id))
            ->when($city, fn ($q) => $q->where('city_id', $city->id))
            ->selectRaw('property_type_id, city_id, COUNT(*) as n')->groupBy('property_type_id', 'city_id')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $types = PropertyType::whereIn('id', $rows->pluck('property_type_id'))->orderBy('sort')->get();
        $cities = City::whereIn('id', $rows->pluck('city_id'))->where('is_active', true)->orderBy('sort')->get()->keyBy('id');

        $out = [];
        foreach ($types as $t) {
            $links = [];
            foreach ($cities as $c) {
                $n = (int) $rows->first(fn ($r) => $r->property_type_id == $t->id && $r->city_id == $c->id)?->n;
                if ($n) {
                    $links[] = ['city' => $c, 'url' => route('properties.type.city', [$t->slugFor(), $c->slugFor()]), 'count' => $n];
                }
            }
            if ($links) {
                $out[] = ['type' => $t, 'url' => route('properties.type', $t->slugFor()), 'count' => array_sum(array_column($links, 'count')), 'cities' => $links];
            }
        }

        return $out;
    }

    /** @return array{types:\Illuminate\Support\Collection, cities:\Illuminate\Support\Collection, developersList:\Illuminate\Support\Collection} */
    private function filterOptions(Country $market): array
    {
        return [
            'types' => PropertyType::orderBy('sort')->get(),
            'cityOptions' => City::where('country_id', $market->id)->where('is_active', true)->orderBy('sort')->get(),
            'developersList' => Developer::where('country_id', $market->id)->where('is_active', true)->developers()->orderBy('name')->get(),
        ];
    }
}
