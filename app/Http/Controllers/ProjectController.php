<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Project;
use App\Models\PropertyType;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $market = $request->attributes->get('market');
        $projects = Project::visible()->where('country_id', $market->id)->with(['city', 'developer'])
            ->when($request->integer('city'), fn ($q, $c) => $q->where('city_id', $c))
            ->when($request->integer('type'), fn ($q, $t) => $q->where('property_type_id', $t))
            ->when($request->integer('developer'), fn ($q, $d) => $q->where('developer_id', $d))
            ->orderByDesc('is_featured')->latest('published_at')
            ->paginate(24)->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'cityOptions' => City::where('country_id', $market->id)->where('is_active', true)->orderBy('sort')->get(),
            'types' => PropertyType::orderBy('sort')->get(),
            'meta' => \App\Support\Meta::forProjects($market, $projects->total(), $projects->currentPage()),
        ]);
    }

    public function show(Request $request, string $project)
    {
        $market = $request->attributes->get('market');
        $model = Project::with(['city', 'developer', 'type'])->where('country_id', $market->id)->find((int) $project);
        if (! $model) {
            $gone = \App\Models\DeletedListing::where('type', 'project')->where('listing_id', (int) $project)->first();
            abort_unless($gone, 404);

            return redirect()->to($gone->redirectUrl(), 301);
        }
        abort_if($model->status !== 'published', 404);
        if ($project !== $model->routeSlug()) {
            return redirect()->route('project', $model->routeSlug(), 301);
        }
        $units = $model->properties()->published()->with('type')
            ->orderByRaw("sale_status = 'off_market'")->orderBy('price')->get();

        return view('projects.show', ['project' => $model, 'units' => $units, 'meta' => \App\Support\Meta::forProject($model, $market)]);
    }
}
