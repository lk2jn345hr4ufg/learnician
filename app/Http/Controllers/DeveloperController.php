<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Developer;
use App\Support\PropertySearch;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    /** Projects on a developer page; the rest are one click away in the projects catalogue. */
    public const PROJECTS_SHOWN = 12;

    public function index(Request $request, ?string $city = null)
    {
        return $this->list($request, $city, 'developer');
    }

    public function agencies(Request $request, ?string $city = null)
    {
        return $this->list($request, $city, 'agency');
    }

    private function list(Request $request, ?string $city, string $kind)
    {
        $market = $request->attributes->get('market');
        $cityModel = $city ? City::where('country_id', $market->id)->whereSlug($city, app()->getLocale())->first() : null;

        $developers = Developer::where('country_id', $market->id)->where('is_active', true)
            ->when($kind === 'agency', fn ($q) => $q->agencies(), fn ($q) => $q->developers())
            ->when($cityModel, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('properties', fn ($p) => $p->visible()->where('city_id', $cityModel->id))
                ->orWhereHas('projects', fn ($p) => $p->visible()->where('city_id', $cityModel->id))))
            ->withCount(['properties' => fn ($q) => $q->available(), 'projects' => fn ($q) => $q->visible()])
            ->orderBy('sort')->orderBy('name')->get();

        $cities = City::where('country_id', $market->id)->where('is_active', true)->orderBy('sort')->get();

        return view('developers.index', compact('developers', 'cities') + ['currentCity' => $cityModel, 'kind' => $kind]);
    }

    public function show(Request $request, string $developer)
    {
        $market = $request->attributes->get('market');
        $dev = Developer::where('slug', $developer)->first()
            ?? Developer::find((int) $developer);
        abort_unless($dev && $dev->is_active, 404);
        // wrong section (/developers/ ↔ /agencies/) or an old id → the canonical URL
        if ($dev->slug !== $developer || $request->route()->getName() !== ($dev->isAgency() ? 'agency' : 'developer')) {
            return redirect()->to($dev->url(), 301);
        }

        $query = PropertySearch::query($market, PropertySearch::filters($request) + ['developer' => $dev->id]);
        $properties = (clone $query)->paginate(PropertySearch::PER_PAGE)->withQueryString();
        $projectsQuery = $dev->projects()->visible()->where('country_id', $market->id);
        $projectsTotal = (clone $projectsQuery)->count();
        $projects = $projectsQuery->with('city')->orderByDesc('is_featured')->latest('published_at')->limit(self::PROJECTS_SHOWN)->get();

        return view('developers.show', [
            'developer' => $dev, 'properties' => $properties, 'projects' => $projects, 'projectsTotal' => $projectsTotal,
            'meta' => \App\Support\Meta::forDeveloper($dev, $market, $query, $properties->total(), $projectsTotal, $properties->currentPage()),
        ]);
    }
}
