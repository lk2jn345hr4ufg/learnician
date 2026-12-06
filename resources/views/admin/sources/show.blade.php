@extends('admin.layout')
@section('title', $source->name)
@section('actions')
    <a href="{{ route('admin.sources.index') }}" class="btn-ghost py-1.5">← Sources</a>
    <a href="{{ route('admin.sources.edit', $source) }}" class="btn-ghost py-1.5">Edit</a>
    <form method="post" action="{{ route('admin.sources.run', $source) }}">@csrf<button class="btn-primary py-1.5">Run now</button></form>
@endsection
@section('content')
<div class="mb-5 grid gap-3 sm:grid-cols-4">
    @foreach (['total' => 'Pages known', 'pending' => 'Waiting review', 'approved' => 'In catalog', 'gone' => 'Gone from site'] as $k => $l)
        <div class="card p-4"><div class="text-xs font-semibold text-slate-500">{{ $l }}</div><div class="mt-1 text-2xl font-extrabold">{{ $stats[$k] }}</div></div>
    @endforeach
</div>
<div class="mb-5 flex flex-wrap items-center gap-2 text-xs">
    <span class="tag {{ $source->is_active ? 'tag-success' : '' }}">{{ $source->is_active ? 'active' : 'disabled' }}</span>
    <span class="tag">{{ $source->entity }}</span><span class="tag">every {{ $source->interval_hours }}h</span>
    <span class="tag">deleted after {{ $source->missing_threshold }} misses</span>
    <span class="tag">{{ $source->auto_apply_updates ? 'auto-apply updates' : 'updates need review' }}</span>
    <a href="{{ $source->base_url }}" target="_blank" class="text-sea-700">{{ $source->base_url }} ↗</a>
</div>

<div class="card mb-6 p-5">
    <form method="post" action="{{ route('admin.sources.test', $source) }}" class="flex flex-wrap items-end gap-3">
        @csrf
        <div class="min-w-72 flex-1"><label class="label">Test (nothing is saved)</label><input name="test_url" class="input" placeholder="Optional: one listing URL to test extraction on. Empty = run discovery + first URL"></div>
        <button class="btn-primary">Test</button>
    </form>
    @if ($test)
        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <div>
                @if ($test['error'])<div class="mb-3 rounded bg-rose-50 p-3 text-rose-800">{{ $test['error'] }}</div>@endif
                @if ($test['log'])<pre class="mb-3 rounded bg-slate-50 p-3 text-xs whitespace-pre-wrap">{{ implode("\n", $test['log']) }}</pre>@endif
                @if ($test['urls'])
                    <div class="mb-1 font-semibold">{{ $test['urls_total'] }} URLs (first 50):</div>
                    <ol class="max-h-96 list-decimal overflow-y-auto pl-6 text-xs">@foreach ($test['urls'] as $u)<li><a href="{{ $u }}" target="_blank" class="text-sea-700">{{ $u }}</a></li>@endforeach</ol>
                @endif
            </div>
            <div>
                @if ($test['data'])
                    <div class="mb-1 font-semibold">Extracted from <a href="{{ $test['url'] }}" target="_blank" class="text-sea-700 break-all">{{ $test['url'] }}</a></div>
                    @if (! empty($test['data']['images']))<div class="mb-2 flex gap-1.5 overflow-x-auto">@foreach (array_slice($test['data']['images'], 0, 8) as $img)<img src="{{ $img }}" class="h-16 w-24 shrink-0 rounded object-cover">@endforeach</div>@endif
                    <table class="tbl">
                        @foreach ($test['data'] as $k => $v)
                            @continue($k === 'images')
                            <tr><td class="w-36 font-semibold text-slate-500">{{ $k }}</td><td class="text-xs">
                                @if ($k === 'units' && is_array($v))
                                <table class="text-xs"><tr class="text-slate-400">@foreach (collect($v)->flatMap(fn ($r) => array_keys($r))->unique() as $col)<th class="pr-3 text-left font-semibold">{{ $col }}</th>@endforeach</tr>
                                @foreach ($v as $row)<tr>@foreach (collect($v)->flatMap(fn ($r) => array_keys($r))->unique() as $col)<td class="pr-3">{{ $row[$col] ?? '' }}</td>@endforeach</tr>@endforeach</table>
                            @else
                                    {{ is_array($v) ? implode(' · ', $v) : \Illuminate\Support\Str::limit(strip_tags((string) $v), 300) }}
                                @endif
                            </td></tr>
                        @endforeach
                        <tr><td class="font-semibold text-slate-500">images</td><td>{{ count($test['data']['images'] ?? []) }}</td></tr>
                    </table>
                @endif
            </div>
        </div>
    @endif
</div>

<div class="card overflow-x-auto">
    <div class="border-b border-slate-100 px-4 py-2.5 font-bold">Runs</div>
    <table class="tbl">
        <thead><tr><th>Started</th><th>Status</th><th>Found</th><th>Fetched</th><th>New</th><th>Updated</th><th>Missing</th><th>Deleted</th><th>Errors</th></tr></thead>
        <tbody>
        @forelse ($runs as $r)
            <tr>
                <td><a href="{{ route('admin.runs.show', $r) }}" class="font-semibold text-sea-700">{{ $r->started_at?->format('d.m.Y H:i') }}</a></td>
                <td>
                    <span class="tag tag-{{ $r->status }}">{{ $r->status }}</span>
                    @if ($r->status === 'running')
                        <form method="post" action="{{ route('admin.runs.stop', $r) }}" class="inline">@csrf<button class="ms-1 text-xs font-semibold text-red-600 hover:underline">stop</button></form>
                    @endif
                </td>
                <td>{{ $r->urls_found }}</td><td>{{ $r->pages_fetched }}</td><td>{{ $r->items_new }}</td><td>{{ $r->items_updated }}</td><td>{{ $r->items_missing }}</td><td>{{ $r->items_deactivated }}</td>
                <td class="{{ $r->errors_count ? 'font-semibold text-rose-700' : '' }}">{{ $r->errors_count }}</td>
            </tr>
        @empty
            <tr><td colspan="9" class="p-6 text-center muted">No runs yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($source->notes)<div class="mt-4 text-xs whitespace-pre-line text-slate-500">{{ $source->notes }}</div>@endif
@endsection
