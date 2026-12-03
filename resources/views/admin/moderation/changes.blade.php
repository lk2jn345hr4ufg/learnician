@extends('admin.layout')
@section('title', 'Change log')
@section('content')
<div class="mb-4 flex gap-2">
    @foreach (['' => 'All', 'new' => 'New', 'updated' => 'Updated', 'gone' => 'Gone', 'returned' => 'Returned'] as $k => $l)
        <a href="{{ route('admin.changes', array_filter(['type' => $k])) }}" class="rounded-lg px-3 py-1.5 font-semibold {{ request('type', '') === $k ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200' }}">{{ $l }}</a>
    @endforeach
</div>
<div class="card overflow-x-auto">
    <table class="tbl">
        <thead><tr><th>When</th><th>Type</th><th>Listing</th><th>Diff</th><th>Applied</th></tr></thead>
        <tbody>
        @foreach ($changes as $ch)
            <tr>
                <td class="whitespace-nowrap text-xs text-slate-500">{{ $ch->created_at->format('d.m.Y H:i') }}</td>
                <td><span class="tag tag-{{ $ch->type }}">{{ $ch->type }}</span></td>
                <td class="max-w-xs"><a href="{{ route('admin.moderation.show', $ch->item) }}" class="font-semibold hover:text-sea-700">{{ $ch->item->data['title'] ?? $ch->item->url }}</a><div class="muted text-xs">{{ $ch->item->source->name }}</div></td>
                <td class="text-xs">@foreach ($ch->diff ?? [] as $f => $c)<div><b>{{ $f }}</b>: {{ is_array($c['old']) ? '[…]' : \Illuminate\Support\Str::limit(strip_tags((string) $c['old']), 50) }} → {{ is_array($c['new']) ? '[…]' : \Illuminate\Support\Str::limit(strip_tags((string) $c['new']), 50) }}</div>@endforeach</td>
                <td>{{ $ch->applied ? '✓' : '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $changes->links() }}</div>
@endsection
