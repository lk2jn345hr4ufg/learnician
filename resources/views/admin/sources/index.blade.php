@extends('admin.layout')
@section('title', 'Scrape sources')
@section('actions')<a href="{{ route('admin.sources.create') }}" class="btn-primary py-1.5">+ New source</a>@endsection
@section('content')
@if ($stuckJobs)
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-2.5 text-amber-800">
        {{ $stuckJobs }} queued job(s) are waiting — scheduled runs need the cron job (see README).
        Locally run <code class="font-mono">php artisan queue:work</code>. "Run now" works without it.
    </div>
@endif
<div class="card overflow-x-auto">
    <table class="tbl">
        <thead><tr><th>Source</th><th>Type</th><th>Every</th><th>Items</th><th>Pending</th><th>Last run</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($sources as $s)
            @php $last = $s->runs->first(); @endphp
            <tr class="{{ $s->is_active ? '' : 'opacity-60' }}">
                <td><a href="{{ route('admin.sources.show', $s) }}" class="font-semibold text-slate-900 hover:text-sea-700">{{ $s->name }}</a><div class="muted text-xs">{{ $s->base_url }}</div></td>
                <td>{{ $s->entity }}<div class="muted text-xs">{{ $s->discovery['type'] ?? '' }}</div></td>
                <td>{{ $s->interval_hours }}h</td>
                <td>{{ $s->items_count }}</td>
                <td>@if ($s->pending_count)<a href="{{ route('admin.moderation', ['source' => $s->id]) }}" class="font-semibold text-amber-700">{{ $s->pending_count }}</a>@else 0 @endif</td>
                <td class="text-xs">@if ($last)<a href="{{ route('admin.runs.show', $last) }}">{{ $last->started_at?->diffForHumans() }}</a><div class="muted">{{ $last->urls_found }} found · {{ $last->items_new }} new · {{ $last->items_updated }} upd</div>@else<span class="muted">never</span>@endif</td>
                <td>@if (! $s->is_active)<span class="tag">disabled</span>@elseif ($s->last_status)<span class="tag tag-{{ $s->last_status }}">{{ $s->last_status }}</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="p-8 text-center muted">No sources.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
