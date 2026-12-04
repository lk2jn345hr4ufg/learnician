<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Developer;
use App\Support\PropertySearch;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    public function index(Request $request, ?string $city = null)
    {
        $market = $request->attributes->get('market');
        $cityModel = $city ? City::where('country_id', $market->id)->whereSlug($city, app()->getLocale())->first() : null;

        $developers = Developer::where('country_id', $market->id)->where('is_active', true)
            ->when($cityModel, fn ($q) => $q->whereHas('properties', fn ($p) => $p->visible()->where('city_id', $cityModel->id))
                ->orWhereHas('projects', fn ($p) => $p->visible()->where('city_id', $cityModel->id)))
            ->withCount(['properties' => fn ($q) => $q->visible()])
            ->orderBy('sort')->orderBy('name')->get();

        $cities = City::where('country_id', $market->id)->where('is_active', true)->orderBy('sort')->get();

        return view('developers.index', compact('developers', 'cities') + ['currentCity' => $cityModel]);
    }

    public function show(Request $request, string $developer)
    {
        $market = $request->attributes->get('market');
        $dev = Developer::where('slug', $developer)->first()
            ?? Developer::find((int) $developer);
        abort_unless($dev && $dev->is_active, 404);
        if ($dev->slug !== $developer) {
            return redirect()->route('developer', $dev->slug, 301);
        }

        $query = PropertySearch::query($market, PropertySearch::filters($request) + ['developer' => $dev->id]);
        $properties = (clone $query)->paginate(PropertySearch::PER_PAGE)->withQueryString();
        $projects = $dev->projects()->visible()->where('country_id', $market->id)->with('city')->latest('published_at')->get();

        return view('developers.show', [
            'developer' => $dev, 'properties' => $properties, 'projects' => $projects,
            'meta' => \App\Support\Meta::forDeveloper($dev, $market, $query, $properties->total(), $projects->count(), $properties->currentPage()),
        ]);
    }
}
