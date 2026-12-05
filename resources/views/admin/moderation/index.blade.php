@extends('admin.layout')
@section('title', 'Moderation')
@section('content')
@php $tabs = ['new' => 'New listings', 'changes' => 'Changes to review', 'gone' => 'Gone from site', 'approved' => 'Approved', 'rejected' => 'Rejected']; @endphp
<div class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($tabs as $k => $label)
        <a href="{{ route('admin.moderation', ['tab' => $k] + request()->only('source')) }}" class="rounded-lg px-3 py-1.5 font-semibold {{ $tab === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">
            {{ $label }} @isset($counts[$k])<span class="ml-1 opacity-60">{{ $counts[$k] }}</span>@endisset
        </a>
    @endforeach
    <form method="get" class="ml-auto"><input type="hidden" name="tab" value="{{ $tab }}">
        <select name="source" class="input w-auto py-1.5" onchange="this.form.submit()"><option value="">All sources</option>@foreach ($sources as $id => $n)<option value="{{ $id }}" @selected(request('source') == $id)>{{ $n }}</option>@endforeach</select>
    </form>
</div>

<form method="post" action="{{ route('admin.moderation.bulk') }}">
    @csrf
    <div class="card overflow-x-auto">
        <table class="tbl">
            <thead><tr>
                <th class="w-8"><input type="checkbox" data-check-all=".item-check"></th>
                <th class="w-24"></th><th>Listing</th><th>Price</th><th>Details</th><th>Source</th><th>Seen</th>
            </tr></thead>
            <tbody>
            @forelse ($items as $item)
                @php $d = $item->data ?? []; @endphp
                <tr>
                    <td><input type="checkbox" name="ids[]" value="{{ $item->id }}" class="item-check"></td>
                    <td>@if (! empty($d['images'][0]))<img src="{{ $d['images'][0] }}" class="h-14 w-20 rounded object-cover" loading="lazy">@endif</td>
                    <td class="max-w-sm">
                        <a href="{{ route('admin.moderation.show', $item) }}" class="font-semibold text-slate-900 hover:text-sea-700">{{ $d['title'] ?? $item->url }}</a>
                        <div class="truncate text-xs text-slate-400"><a href="{{ $item->url }}" target="_blank">{{ $item->url }}</a></div>
                        @if ($item->last_error)<div class="text-xs text-amber-700">{{ $item->last_error }}</div>@endif
                        @if ($item->pending_changes)<div class="mt-1 text-xs text-violet-700">Changed: {{ implode(', ', array_keys($item->pending_changes)) }}</div>@endif
                        @if ($item->is_gone)<span class="tag tag-gone">gone</span>@endif
                    </td>
                    <td class="whitespace-nowrap font-semibold">{{ isset($d['price']) ? money($d['price'], $d['currency'] ?? 'EUR') : '—' }}</td>
                    <td class="text-xs text-slate-500">{{ collect([isset($d['bedrooms']) ? $d['bedrooms'] . ' bd' : null, isset($d['area_covered']) ? num($d['area_covered']) . ' m²' : null, $d['city'] ?? null, $d['sale_status'] ?? null])->filter()->join(' · ') }}</td>
                    <td class="text-xs">{{ $item->source->name }}<div class="muted">{{ $item->source->entity }}</div></td>
                    <td class="whitespace-nowrap text-xs text-slate-500">{{ $item->last_seen_at?->diffForHumans() }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-10 text-center muted">Nothing to review 🎉</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($items->isNotEmpty())
        <div class="mt-3 flex gap-2">
            @if ($tab === 'new')
                <button name="action" value="approve" class="btn-primary py-1.5" onclick="return confirm('Publish selected with auto-detected city/type?')">Approve selected</button>
                <button name="action" value="reject" class="btn-ghost py-1.5">Reject selected</button>
            @elseif ($tab === 'changes')
                <button name="action" value="apply" class="btn-primary py-1.5">Apply selected changes</button>
            @endif
        </div>
    @endif
</form>
<div class="mt-4">{{ $items->links() }}</div>
@endsection
