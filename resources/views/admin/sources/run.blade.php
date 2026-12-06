@extends('admin.layout')
@section('title', 'Run #' . $run->id . ' — ' . $run->source->name)
@section('actions')
    @if ($run->status === 'running')
        <form method="post" action="{{ route('admin.runs.stop', $run) }}" class="inline">@csrf<button class="btn-danger py-1.5">■ Stop</button></form>
    @endif
    <a href="{{ route('admin.sources.show', $run->source) }}" class="btn-ghost py-1.5">← Source</a>
@endsection
@section('content')
<div class="mb-4 flex flex-wrap gap-2 text-xs">
    <span class="tag tag-{{ $run->status }}">{{ $run->status }}</span>
    <span class="tag">started {{ $run->started_at?->format('d.m.Y H:i:s') }}</span>
    @if ($run->finished_at)<span class="tag">took {{ $run->started_at->diffForHumans($run->finished_at, true) }}</span>@endif
    <span class="tag">{{ $run->urls_found }} found</span><span class="tag">{{ $run->pages_fetched }} fetched</span>
    <span class="tag tag-new">{{ $run->items_new }} new</span><span class="tag tag-updated">{{ $run->items_updated }} updated</span>
    <span class="tag tag-gone">{{ $run->items_deactivated }} off market</span><span class="tag">{{ $run->errors_count }} errors</span>
</div>
<pre class="card overflow-x-auto p-4 text-xs whitespace-pre-wrap">{{ $run->log ?: '—' }}</pre>
@if ($run->status === 'running')<script>setTimeout(() => location.reload(), 10000)</script>@endif
@endsection
