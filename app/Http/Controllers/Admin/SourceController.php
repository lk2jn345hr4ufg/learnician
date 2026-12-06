<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunScrapeNow;
use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\PropertyType;
use App\Models\ScrapeRun;
use App\Models\ScrapeSource;
use App\Scraping\Discovery;
use App\Scraping\Extractor;
use App\Scraping\Fetcher;
use Illuminate\Http\Request;

class SourceController extends Controller
{
    public function index(Request $request)
    {
        $sources = ScrapeSource::with(['developer', 'runs' => fn ($q) => $q->limit(1)])
            ->withCount(['items', 'items as pending_count' => fn ($q) => $q->where('state', 'pending')->where('is_gone', false)])
            ->when($request->integer('developer_id'), fn ($q, $d) => $q->where('developer_id', $d))
            ->orderByDesc('is_active')->orderBy('name')->get();

        // Jobs waiting >3 min = no worker/cron is processing the queue.
        $stuckJobs = \Illuminate\Support\Facades\DB::table('jobs')->where('created_at', '<', now()->subMinutes(3)->timestamp)->count();

        return view('admin.sources.index', compact('sources', 'stuckJobs'));
    }

    public function create(Request $request)
    {
        $source = new ScrapeSource([
            'developer_id' => $request->integer('developer_id') ?: null,
            'entity' => 'property', 'interval_hours' => 24, 'missing_threshold' => 3, 'auto_apply_updates' => true,
            'discovery' => ['type' => 'sitemap', 'url' => '', 'include' => ''],
            'extraction' => (object) [], 'defaults' => ['locale' => 'en'],
        ]);
        if ($source->developer_id && ($dev = Developer::find($source->developer_id))) {
            $source->name = $dev->name;
            $source->base_url = $dev->website;
            $source->country_id = $dev->country_id;
            $source->discovery = ['type' => 'sitemap', 'url' => rtrim((string) $dev->website, '/') . '/sitemap.xml', 'include' => ''];
        }

        return $this->form($source);
    }

    public function edit(ScrapeSource $source)
    {
        return $this->form($source);
    }

    private function form(ScrapeSource $source)
    {
        return view('admin.sources.form', [
            'source' => $source,
            'developers' => Developer::orderBy('name')->get(),
            'countries' => Country::all(),
            'cities' => City::orderBy('sort')->get(),
            'types' => PropertyType::orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $source = new ScrapeSource;
        $this->save($request, $source);

        return redirect()->route('admin.sources.show', $source)->with('ok', 'Saved. Press "Test" to check it.');
    }

    public function update(Request $request, ScrapeSource $source)
    {
        $this->save($request, $source);

        return redirect()->route('admin.sources.show', $source)->with('ok', 'Saved');
    }

    public function destroy(ScrapeSource $source)
    {
        $source->delete();

        return redirect()->route('admin.sources.index')->with('ok', 'Deleted');
    }

    private function save(Request $request, ScrapeSource $source): void
    {
        $data = $request->validate([
            'name' => 'required|string|max:190',
            'developer_id' => 'nullable|exists:developers,id',
            'country_id' => 'required|exists:countries,id',
            'base_url' => 'required|url',
            'entity' => 'required|in:property,project',
            'discovery' => 'required|json',
            'extraction' => 'nullable|json',
            'interval_hours' => 'required|integer|min:1|max:720',
            'missing_threshold' => 'required|integer|min:1|max:30',
            'notes' => 'nullable|string',
            'default_city_id' => 'nullable|integer',
            'default_type_id' => 'nullable|integer',
            'default_locale' => 'required|in:en,uk,ru',
        ]);
        $source->fill([
            'name' => $data['name'], 'developer_id' => $data['developer_id'] ?? null, 'country_id' => $data['country_id'],
            'base_url' => $data['base_url'], 'entity' => $data['entity'],
            'discovery' => json_decode($data['discovery'], true),
            'extraction' => json_decode($data['extraction'] ?: '{}', true),
            'defaults' => array_filter([
                'locale' => $data['default_locale'],
                'city_id' => $data['default_city_id'] ?? null,
                'property_type_id' => $data['default_type_id'] ?? null,
            ]),
            'interval_hours' => $data['interval_hours'], 'missing_threshold' => $data['missing_threshold'],
            'auto_apply_updates' => $request->boolean('auto_apply_updates'),
            'is_active' => $request->boolean('is_active'),
            'notes' => $data['notes'] ?? null,
        ])->save();
    }

    public function show(ScrapeSource $source)
    {
        $source->load('developer');

        return view('admin.sources.show', [
            'source' => $source,
            'runs' => $source->runs()->limit(20)->get(),
            'stats' => [
                'total' => $source->items()->count(),
                'pending' => $source->items()->where('state', 'pending')->where('is_gone', false)->count(),
                'approved' => $source->items()->where('state', 'approved')->count(),
                'gone' => $source->items()->where('is_gone', true)->count(),
            ],
            'test' => session('test'),
        ]);
    }

    /** Dry run: discover URLs and extract one page, without saving anything. */
    public function test(Request $request, ScrapeSource $source, Discovery $discovery, Fetcher $fetcher, Extractor $extractor)
    {
        @set_time_limit(180);
        $result = ['urls' => [], 'log' => [], 'data' => null, 'url' => null, 'error' => null];
        try {
            if (! $request->filled('test_url')) {
                $found = $discovery->discover(array_merge($source->discovery ?? [], ['limit' => 1000]), $source->base_url);
                $result['urls'] = $found['urls'];
                $result['log'] = $found['log'];
            }
            $result['url'] = $request->input('test_url') ?: ($result['urls'][0] ?? null);
            if ($result['url']) {
                $page = $fetcher->get($result['url']);
                $result['data'] = $extractor->extract($page['body'], $result['url'], $source->extraction ?? []);
            }
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }
        $result['urls_total'] = count($result['urls']);
        $result['urls'] = array_slice($result['urls'], 0, 50);

        return redirect()->route('admin.sources.show', $source)->with('test', $result);
    }

    public function run(ScrapeSource $source)
    {
        $running = $source->runs()->where('status', 'running')->where('started_at', '>', now()->subHours(6))->first();
        if ($running) {
            return redirect()->route('admin.runs.show', $running)->with('ok', 'This source is already running.');
        }

        RunScrapeNow::dispatchAfterResponse($source->id);

        return back()->with('ok', 'Started. Refresh this page in a minute to see the run below — big sites take several minutes (1.5 s per page).');
    }

    public function stop(ScrapeRun $run, \App\Scraping\ScrapeRunner $runner)
    {
        $runner->cancel($run, auth()->user()?->email ?? 'admin');

        return back()->with('ok', "Run #{$run->id} stopped. The page being fetched right now still finishes.");
    }

    public function runLog(ScrapeRun $run)
    {
        return view('admin.sources.run', ['run' => $run->load('source')]);
    }
}
