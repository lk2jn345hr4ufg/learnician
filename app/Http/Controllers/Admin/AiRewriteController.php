<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunRewriteNow;
use App\Models\AiRewrite;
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

        return view('admin.ai.index', [
            'enabled' => $ai->enabled(), 'stats' => $stats, 'pending' => $pending, 'usage' => $usage, 'avgCost' => $avgCost,
            'log' => AiRewrite::with('subject')->latest('id')->limit(30)->get(),
        ]);
    }

    public function run(Request $request)
    {
        RunRewriteNow::dispatchAfterResponse($request->input('type', 'all'));

        return back()->with('ok', 'Started a batch of up to ' . config('ai.batch') . ' listings. Refresh in a minute or two to see the log.');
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
            : 'Failed: ' . $r['error'])->with('preview', $r['ok'] ? ['title' => ($m->tr('name') ?? $m->tr('title')), 'texts' => $r['texts'], 'original' => $m->sourceDescription()] : null);
    }
}
