@extends('admin.layout')
@section('title', 'Redirects')
@section('actions')
    <a href="{{ route('admin.redirects.export') }}" class="btn-ghost py-1.5">Export CSV</a>
    <a href="{{ route('admin.redirects.create') }}" class="btn-primary py-1.5">+ New redirect</a>
@endsection
@section('content')
@php $tabs = ['manual' => 'Redirects', '404' => '404 log', 'auto' => 'Deleted listings (auto)']; @endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($tabs as $k => $label)
        <a href="{{ route('admin.redirects.index', ['tab' => $k]) }}" class="rounded-lg px-3 py-1.5 font-semibold {{ $tab === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">
            {{ $label }} <span class="ml-1 opacity-60">{{ $counts[$k] }}</span>
        </a>
    @endforeach
    <form method="get" class="ml-auto flex gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input name="q" value="{{ $q }}" placeholder="Search…" class="input w-56 py-1.5">
        @if ($tab === '404' && request()->boolean('ignored'))<input type="hidden" name="ignored" value="1">@endif
    </form>
</div>

{{-- Tester --}}
<form method="get" class="card mb-4 flex flex-wrap items-center gap-2 p-3">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <span class="font-semibold text-slate-600">Test a URL:</span>
    <input name="test" value="{{ request('test') }}" placeholder="/old/page or https://learnician.com/old/page" class="input w-96 py-1.5">
    <button class="btn-ghost py-1.5">Check</button>
    @isset($testResult)
        @if ($testResult)
            <span class="text-emerald-700">→ <b>{{ $testResult['to'] }}</b> ({{ $testResult['rule']->status }}, rule <a class="underline" href="{{ route('admin.redirects.edit', $testResult['rule']) }}">#{{ $testResult['rule']->id }}</a> {{ $testResult['rule']->match_type }})</span>
        @else
            <span class="text-slate-500">No manual rule matches (listing pages may still redirect automatically).</span>
        @endif
    @endisset
</form>

@if ($tab === 'manual')
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>From</th><th>To</th><th>Code</th><th>Hits</th><th>Last hit</th><th></th></tr></thead>
            <tbody>
            @forelse ($redirects as $r)
                <tr class="{{ $r->is_active ? '' : 'opacity-50' }}">
                    <td class="max-w-md break-all font-mono text-xs">{{ $r->from_path }} @if ($r->match_type !== 'exact')<span class="tag">{{ $r->match_type }}</span>@endif</td>
                    <td class="max-w-md break-all font-mono text-xs"><a href="{{ str_starts_with($r->to_url, 'http') ? $r->to_url : url($r->to_url) }}" target="_blank" class="text-sea-700">{{ $r->to_url }}</a></td>
                    <td>{{ $r->status }}</td>
                    <td>{{ $r->hits }}</td>
                    <td class="text-xs text-slate-500">{{ $r->last_hit_at?->diffForHumans() ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right">
                        <a href="{{ route('admin.redirects.edit', $r) }}" class="font-semibold text-sea-700">Edit</a>
                        <form method="post" action="{{ route('admin.redirects.destroy', $r) }}" class="inline" onsubmit="return confirm('Delete this redirect?')">@csrf @method('delete')<button class="ml-2 text-xs text-rose-600">Delete</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-8 text-center muted">No redirects yet. Add one, import a list below, or create them from the 404 log.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $redirects->links() }}</div>

    <form method="post" action="{{ route('admin.redirects.import') }}" class="card mt-6 max-w-3xl p-5">
        @csrf
        <div class="font-bold">Bulk import</div>
        <p class="mt-1 text-xs text-slate-500">One per line: <code>/old-path /new-path [301|302]</code>. A path ending with <code>*</code> redirects the whole section (use <code>$1</code> in the target for the rest of the path). Existing rules with the same "from" are updated.</p>
        <textarea name="lines" rows="6" class="input mt-3 font-mono text-xs" placeholder="/en/articles/old-news /cyprus/en/blog&#10;/old-catalog/* /cyprus/en/properties 301&#10;/kz/ru/old/* /kz/ru/$1"></textarea>
        <button class="btn-primary mt-3 py-1.5">Import</button>
    </form>

@elseif ($tab === '404')
    <div class="mb-3 flex items-center gap-3 text-xs">
        <a href="{{ route('admin.redirects.index', ['tab' => '404']) }}" class="{{ request()->boolean('ignored') ? 'text-slate-500' : 'font-bold' }}">Active</a>
        <a href="{{ route('admin.redirects.index', ['tab' => '404', 'ignored' => 1]) }}" class="{{ request()->boolean('ignored') ? 'font-bold' : 'text-slate-500' }}">Ignored</a>
        <form method="post" action="{{ route('admin.redirects.clear404', ['ignored' => request()->boolean('ignored') ? 1 : 0]) }}" class="ml-auto" onsubmit="return confirm('Clear this list?')">@csrf<button class="text-rose-600">Clear list</button></form>
    </div>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>URL that returned 404</th><th>Hits</th><th>Last seen</th><th>Came from</th><th></th></tr></thead>
            <tbody>
            @forelse ($logs as $l)
                <tr>
                    <td class="max-w-lg break-all font-mono text-xs"><a href="{{ url($l->path) }}" target="_blank">{{ $l->path }}</a></td>
                    <td class="font-semibold">{{ $l->hits }}</td>
                    <td class="whitespace-nowrap text-xs text-slate-500">{{ $l->last_seen_at?->diffForHumans() }}</td>
                    <td class="max-w-xs truncate text-xs text-slate-500">{{ $l->referer }}</td>
                    <td class="whitespace-nowrap text-right">
                        <a href="{{ route('admin.redirects.create', ['from' => $l->path]) }}" class="btn-primary px-2.5 py-1 text-xs">Redirect…</a>
                        <form method="post" action="{{ route('admin.redirects.ignore', $l) }}" class="inline">@csrf<button class="btn-ghost px-2.5 py-1 text-xs">{{ $l->is_ignored ? 'Restore' : 'Ignore' }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-8 text-center muted">No 404s recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>

@else
    <p class="mb-3 text-xs text-slate-500">Created automatically when a property or project is deleted (gone from the developer site or deleted in admin). All language versions of the old URL redirect 301 here. To change a target, add a manual redirect for that URL — manual rules win.</p>
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Deleted</th><th>Old URL</th><th>Redirects to</th><th>Why</th><th>When</th></tr></thead>
            <tbody>
            @forelse ($deleted as $d)
                <tr>
                    <td><span class="tag">{{ $d->type }} #{{ $d->listing_id }}</span> {{ $d->title }}</td>
                    <td class="font-mono text-xs">{{ $deletedUrls[$d->id][0] }}</td>
                    <td class="max-w-md break-all font-mono text-xs"><a href="{{ $deletedUrls[$d->id][1] }}" target="_blank" class="text-sea-700">{{ parse_url($deletedUrls[$d->id][1], PHP_URL_PATH) }}</a></td>
                    <td class="text-xs">{{ $d->reason === 'gone_from_source' ? 'gone from developer site' : 'deleted in admin' }}</td>
                    <td class="whitespace-nowrap text-xs text-slate-500">{{ $d->created_at->format('d.m.Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-8 text-center muted">Nothing deleted yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $deleted->links() }}</div>
@endif
@endsection
