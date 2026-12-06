<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunRewriteNow;
use App\Models\AiRewrite;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use App\Models\Project;
use App\Models\Property;
use App\Support\DescriptionRewriter;
use Illuminate\Http\Request;

/** Admin → AI rewrite: status, costs, run a batch, try one listing. */
class AiRewriteController extends Controller
{
    public function index(DescriptionRewriter $ai)
    {
        $stats = [];
        foreach (['project' => Project::class, 'property' => Property::class] as $key => $class) {
            $base = $class::query()->when(config('ai.only_published'), fn ($q) => $q->where('status', 'published'))->whereNotNull('description');
            $stats[$key] = [
                'total' => (clone $base)->count(),
                'rewritten' => (clone $base)->whereNotNull('ai_rewritten_at')->count(),
                'locked' => (clone $base)->where('ai_locked', true)->count(),
            ];
        }
        $pending = $ai->candidates('all', 5000)->countBy(fn ($m) => $m->getMorphClass())->all();

        $month = AiRewrite::where('created_at', '>=', now()->subDays(30));
        $usage = [
            'calls' => (clone $month)->count(),
            'errors' => (clone $month)->where('status', 'error')->count(),
            'in' => (int) (clone $month)->sum('input_tokens'),
            'out' => (int) (clone $month)->sum('output_tokens'),
        ];
        $usage['cost'] = ($usage['in'] * config('ai.gemini.price_input') + $usage['out'] * config('ai.gemini.price_output')) / 1_000_000;
        $okCalls = max(1, $usage['calls'] - $usage['errors']);
        $avgCost = $usage['calls'] > $usage['errors'] ? $usage['cost'] / $okCalls : null;

        $key = (string) config('ai.gemini.key');

        $developers = \App\Models\Developer::orderBy('name')
            ->withCount([
                'projects' => fn ($q) => $q->where('status', 'published')->whereNotNull('description'),
                'properties' => fn ($q) => $q->where('status', 'published')->whereNotNull('description'),
                'projects as projects_done_count' => fn ($q) => $q->where('status', 'published')->whereNotNull('ai_rewritten_at'),
                'properties as properties_done_count' => fn ($q) => $q->where('status', 'published')->whereNotNull('ai_rewritten_at'),
            ])->get()->filter(fn ($d) => $d->projects_count + $d->properties_count > 0);

        return view('admin.ai.index', [
            'queue' => $this->queueStatus(),
            'developers' => $developers,
            'keyFromEnv' => $key !== '' && Setting::get('ai.gemini.key') === null,
            'enabled' => $ai->enabled(), 'stats' => $stats, 'pending' => $pending, 'usage' => $usage, 'avgCost' => $avgCost,
            'log' => AiRewrite::with('subject.country')->latest('id')->limit(30)->get(),
        ]);
    }

    public function run(Request $request, DescriptionRewriter $ai)
    {
        $type = in_array($request->input('type'), ['all', 'project', 'property'], true) ? $request->input('type') : 'all';

        // One developer/agency: all its listings, put on the queue (processed by the cron within minutes).
        if ($developerId = (int) $request->input('developer_id')) {
            $dev = \App\Models\Developer::findOrFail($developerId);
            $items = $ai->candidates($type, 100000, $dev->id, $request->boolean('force'));
            if ($items->isEmpty()) {
                return back()->with('ok', "{$dev->name}: nothing to rewrite" . ($request->boolean('force') ? '.' : ' — all done. Tick "also redo" to rewrite them again.'));
            }
            $n = $ai->queue($items);
            $calls = $items->count();
            $est = $this->estimate($calls);

            return back()->with('ok', "{$dev->name}: {$n} listing(s) queued" . ($est ? sprintf(' (≈ $%.2f)', $est) : '')
                . '. They are processed by the cron in the background, ~5 per minute — watch the log below.');
        }

        \Illuminate\Support\Facades\Cache::put('ai.rewrite.batch_started', now()->timestamp, now()->addMinutes(30));
        RunRewriteNow::dispatchAfterResponse($type);

        return back()->with('ok', 'Started a batch of up to ' . config('ai.batch') . ' listings. Refresh in a minute or two to see the log.');
    }

    /** Average real cost per listing from the log (null until there is a history). */
    private function estimate(int $listings): ?float
    {
        $ok = AiRewrite::where('status', 'ok')->latest('id')->limit(200)->get();
        if ($ok->isEmpty()) {
            return null;
        }

        return $ok->avg(fn ($r) => $r->cost()) * $listings;
    }

    /** Rewrite one listing now and show the result (by admin URL, public URL or "project:12"). */
    public function one(Request $request, DescriptionRewriter $ai)
    {
        $ref = trim((string) $request->input('ref'));
        $m = null;
        if (preg_match('#(project|property)[:/](\d+)#', $ref, $x) || preg_match('#/(project|propert(?:y|ies))/(\d+)#', $ref, $x)) {
            $m = (str_starts_with($x[1], 'project') ? Project::class : Property::class)::find((int) $x[2]);
        }
        if (! $m) {
            return back()->withInput()->withErrors(['ref' => 'Paste a listing URL (…/property/123-… or /admin/projects/12/edit) or project:12 / property:345.']);
        }
        $r = $ai->rewrite($m);

        return back()->with($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'Rewritten: ' . ($m->tr('name') ?? $m->tr('title')) . ' (' . implode(', ', array_keys($r['texts'])) . ', ' . $r['input_tokens'] . '+' . $r['output_tokens'] . ' tokens).'
            : 'Failed: ' . $r['error'])->with('preview', $r['ok'] ? ['title' => ($m->tr('name') ?? $m->tr('title')), 'url' => $m->publicUrl(), 'texts' => $r['texts'], 'original' => $m->sourceDescription()] : null);
    }

    /** Save key / model / automation from the admin (stored in `settings`, the key encrypted). */
    public function settings(Request $request)
    {
        $data = $request->validate([
            'key' => 'nullable|string|max:200',
            'model' => 'required|string|max:80',
            'custom_model' => 'nullable|string|max:80|regex:/^[a-z0-9][a-z0-9.\-]*$/',
            'price_input' => 'nullable|numeric|min:0|max:100',
            'price_output' => 'nullable|numeric|min:0|max:100',
            'temperature' => 'required|numeric|min:0|max:2',
            'batch' => 'required|integer|min:1|max:500',
            'rpm' => 'nullable|integer|min:1|max:2000',
            'auto' => 'nullable|boolean',
        ]);

        // The field shows the current key: changed → save, cleared → remove the saved one (.env key, if any, applies again).
        $key = trim((string) ($data['key'] ?? ''));
        if ($key !== (string) config('ai.gemini.key') || $key === '') {
            Setting::put('ai.gemini.key', $key === '' ? null : $key);
        }

        $model = $data['model'] === '_custom' ? trim((string) $data['custom_model']) : $data['model'];
        if ($model === '') {
            return back()->withInput()->withErrors(['custom_model' => 'Enter the model ID, e.g. gemini-3.1-flash-lite.']);
        }
        $known = config('ai.models')[$model] ?? null;      // not config("ai.models.$model"): model IDs contain dots
        Setting::put('ai.gemini.model', $model);
        Setting::put('ai.gemini.price_input', (float) ($known['in'] ?? $data['price_input'] ?? 0));
        Setting::put('ai.gemini.price_output', (float) ($known['out'] ?? $data['price_output'] ?? 0));
        Setting::put('ai.gemini.temperature', (float) $data['temperature']);
        Setting::put('ai.batch', (int) $data['batch']);
        Setting::put('ai.gemini.rpm', (int) ($data['rpm'] ?? config('ai.gemini.rpm')));
        Setting::put('ai.auto', $request->boolean('auto'));

        return redirect()->route('admin.ai.index')->with('ok', "Saved. Model: {$model}" . ($request->boolean('auto') ? ', automatic hourly rewrite on.' : '.'));
    }

    /** Check the key and list the models it can use for text generation. */
    public function check()
    {
        $key = (string) Setting::get('ai.gemini.key', config('ai.gemini.key'));
        if ($key === '') {
            return back()->with('error', 'No API key saved yet.');
        }
        try {
            $r = Http::timeout(20)->withHeaders(['x-goog-api-key' => $key])
                ->get(rtrim(config('ai.gemini.endpoint'), '/') . '/models', ['pageSize' => 1000]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Cannot reach Google: ' . $e->getMessage());
        }
        if (! $r->successful()) {
            return back()->with('error', 'Key rejected (HTTP ' . $r->status() . '): ' . ($r->json('error.message') ?? 'unknown error'));
        }
        $models = collect($r->json('models', []))
            ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => str_replace('models/', '', $m['name']))
            ->filter(fn ($n) => str_starts_with($n, 'gemini'))->sort()->values()->all();
        $current = config('ai.gemini.model');

        return back()->with(in_array($current, $models, true) ? 'ok' : 'error',
            'Key works. ' . count($models) . ' text models available.' . (in_array($current, $models, true) ? " Current model {$current} is available." : " Current model {$current} is NOT in the list — choose another one."))
            ->with('available_models', $models);
    }

    /** What is waiting in the database queue for rewriting, and whether the worker (cron) is alive. */
    private function queueStatus(): array
    {
        $refs = fn ($payload) => rescue(fn () => count(unserialize(json_decode($payload, true)['data']['command'])->refs), 0, false);
        $jobs = \Illuminate\Support\Facades\DB::table('jobs')->where('payload', 'like', '%RewriteListings%')->get(['payload', 'reserved_at', 'created_at']);
        $failed = \Illuminate\Support\Facades\DB::table('failed_jobs')->where('payload', 'like', '%RewriteListings%')->latest('failed_at')->get(['uuid', 'exception', 'failed_at', 'payload']);
        $oldest = $jobs->min('created_at');
        $lastOk = AiRewrite::latest('id')->value('created_at');

        return [
            'jobs' => $jobs->count(),
            'listings' => $jobs->sum(fn ($j) => $refs($j->payload)),
            'running' => $jobs->whereNotNull('reserved_at')->count(),
            'failed' => $failed->count(),
            'failed_listings' => $failed->sum(fn ($j) => $refs($j->payload)),
            'last_error' => $failed->first() ? \Illuminate\Support\Str::before($failed->first()->exception, "\n") : null,
            'last_activity' => $lastOk ? \Illuminate\Support\Carbon::parse($lastOk) : null,
            // a "Run now" batch started in the last 30 min and not stopped since, with activity in the last 2 min
            'batch_running' => ($b = \Illuminate\Support\Facades\Cache::get('ai.rewrite.batch_started')) && ! \App\Jobs\RewriteListings::stoppedSince($b)
                && $lastOk && \Illuminate\Support\Carbon::parse($lastOk)->gt(now()->subMinutes(2)),
            // waiting > 3 min and nothing processed for 3 min → the cron (queue worker) isn't running
            'stalled' => $oldest && \Illuminate\Support\Carbon::createFromTimestamp($oldest)->lt(now()->subMinutes(3))
                && (! $lastOk || \Illuminate\Support\Carbon::parse($lastOk)->lt(now()->subMinutes(3))),
        ];
    }

    /** Process the queue right now (after the response), in case the cron is slow or missing. */
    public function work()
    {
        dispatch(function () {
            @set_time_limit(0);
            \Illuminate\Support\Facades\Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 240, '--tries' => 1]);
        })->afterResponse();

        return back()->with('ok', 'Processing the queue for up to 4 minutes in the background. Refresh to watch the progress.');
    }

    /** Stop everything: drop waiting jobs, and tell running ones (queue or "Run now" batch) to stop after the current listing. */
    public function stop()
    {
        \Illuminate\Support\Facades\Cache::forever(\App\Jobs\RewriteListings::STOP_KEY, now()->timestamp);
        $jobs = \Illuminate\Support\Facades\DB::table('jobs')->where('payload', 'like', '%RewriteListings%')->whereNull('reserved_at');
        $refs = fn ($payload) => rescue(fn () => count(unserialize(json_decode($payload, true)['data']['command'])->refs), 0, false);
        $dropped = (clone $jobs)->get(['payload'])->sum(fn ($j) => $refs($j->payload));
        $jobs->delete();

        return back()->with('ok', "Stopped. {$dropped} waiting listing(s) removed from the queue; a listing being rewritten right now still finishes (a few seconds).");
    }

    /** Failed rewrite jobs: retry or forget. */
    public function failed(Request $request)
    {
        $uuids = \Illuminate\Support\Facades\DB::table('failed_jobs')->where('payload', 'like', '%RewriteListings%')->pluck('uuid');
        if ($request->input('action') === 'retry') {
            foreach ($uuids as $u) {
                \Illuminate\Support\Facades\Artisan::call('queue:retry', ['id' => [$u]]);
            }

            return back()->with('ok', $uuids->count() . ' failed job(s) put back on the queue.');
        }
        \Illuminate\Support\Facades\DB::table('failed_jobs')->whereIn('uuid', $uuids)->delete();

        return back()->with('ok', 'Failed jobs cleared.');
    }
}
