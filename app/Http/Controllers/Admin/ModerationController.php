<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Developer;
use App\Models\Project;
use App\Models\PropertyType;
use App\Models\ScrapeChange;
use App\Models\ScrapedItem;
use App\Models\ScrapeSource;
use App\Scraping\Applier;
use Illuminate\Http\Request;

class ModerationController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'new');
        $q = ScrapedItem::with(['source.developer', 'target'])
            ->when($request->integer('source'), fn ($q, $s) => $q->where('scrape_source_id', $s));

        match ($tab) {
            'changes' => $q->whereNotNull('pending_changes')->where('state', 'approved'),
            'gone' => $q->where('is_gone', true)->where('state', 'approved')->latest('updated_at'),
            'rejected' => $q->where('state', 'rejected'),
            'approved' => $q->where('state', 'approved'),
            default => $q->where('state', 'pending')->where('is_gone', false),
        };

        $counts = [
            'new' => ScrapedItem::where('state', 'pending')->where('is_gone', false)->count(),
            'changes' => ScrapedItem::whereNotNull('pending_changes')->where('state', 'approved')->count(),
            'gone' => ScrapedItem::where('is_gone', true)->where('state', 'approved')->count(),
        ];

        return view('admin.moderation.index', [
            'items' => $q->latest('id')->paginate(40)->withQueryString(),
            'tab' => $tab, 'counts' => $counts,
            'sources' => ScrapeSource::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(ScrapedItem $item, Applier $applier)
    {
        $item->load(['source.developer', 'target', 'changes']);
        $data = $item->data ?? [];
        $source = $item->source;

        return view('admin.moderation.show', [
            'item' => $item, 'data' => $data,
            'suggest' => [
                'city_id' => $item->target->city_id ?? $applier->resolveCity($data, $source),
                'property_type_id' => $item->target->property_type_id ?? $applier->resolveType($data, $source),
                'developer_id' => $item->target->developer_id ?? $source->developer_id,
                'project_id' => $item->target->project_id ?? null,
            ],
            'cities' => City::where('country_id', $source->country_id)->orderBy('sort')->get(),
            'types' => PropertyType::orderBy('sort')->get(),
            'developers' => Developer::orderBy('name')->get(),
            'projects' => Project::where('country_id', $source->country_id)->when($source->developer_id, fn ($q) => $q->where('developer_id', $source->developer_id))->get(),
        ]);
    }

    public function approve(Request $request, ScrapedItem $item, Applier $applier)
    {
        $o = $request->validate([
            'title' => 'nullable|string|max:255', 'city_id' => 'nullable|integer', 'property_type_id' => 'nullable|integer',
            'developer_id' => 'nullable|integer', 'project_id' => 'nullable|integer', 'publish' => 'nullable|boolean',
        ]);
        $o['publish'] = $request->boolean('publish', true);
        $record = $applier->approve($item, array_filter($o, fn ($v) => $v !== null && $v !== ''));

        return $this->next($item, 'Approved: ' . ($record->tr('title') ?? $record->tr('name')));
    }

    public function reject(ScrapedItem $item)
    {
        $item->update(['state' => 'rejected']);

        return $this->next($item, 'Rejected');
    }

    public function applyChanges(ScrapedItem $item, Applier $applier)
    {
        if ($item->target && $item->pending_changes) {
            $applier->applyDiff($item->target, $item->pending_changes, $item->source);
            ScrapeChange::where('scraped_item_id', $item->id)->where('type', 'updated')->update(['applied' => true]);
        }
        $item->update(['pending_changes' => null]);

        return back()->with('ok', 'Changes applied');
    }

    public function bulk(Request $request, Applier $applier)
    {
        $ids = (array) $request->input('ids', []);
        $n = 0;
        $failed = [];
        foreach (ScrapedItem::whereIn('id', $ids)->get() as $item) {
            try {
                if ($request->input('action') === 'approve' && $item->state !== 'approved') {
                    $applier->approve($item);
                    $n++;
                } elseif ($request->input('action') === 'reject') {
                    $item->update(['state' => 'rejected']);
                    $n++;
                } elseif ($request->input('action') === 'apply' && $item->pending_changes && $item->target) {
                    $applier->applyDiff($item->target, $item->pending_changes, $item->source);
                    $item->update(['pending_changes' => null]);
                    $n++;
                }
            } catch (\Throwable $e) {
                report($e);
                $failed[] = "#{$item->id}: " . \Illuminate\Support\Str::limit($e->getMessage(), 120);
            }
        }

        $msg = "{$n} item(s) processed";
        if ($failed) {
            $msg .= '. Failed ' . count($failed) . ': ' . implode('; ', array_slice($failed, 0, 5));
        }

        return back()->with('ok', $msg);
    }

    public function changes(Request $request)
    {
        $changes = ScrapeChange::with('item.source', 'item.target')
            ->when($request->get('type'), fn ($q, $t) => $q->where('type', $t))
            ->latest('id')->paginate(60)->withQueryString();

        return view('admin.moderation.changes', compact('changes'));
    }

    private function next(ScrapedItem $item, string $msg)
    {
        $next = ScrapedItem::where('state', 'pending')->where('is_gone', false)->where('id', '>', $item->id)->orderBy('id')->first()
            ?? ScrapedItem::where('state', 'pending')->where('is_gone', false)->where('id', '!=', $item->id)->orderBy('id')->first();

        return ($next ? redirect()->route('admin.moderation.show', $next) : redirect()->route('admin.moderation'))->with('ok', $msg);
    }
}
