@extends('admin.layout')
@section('title', $data['title'] ?? 'Item #' . $item->id)
@section('actions')
    <a href="{{ route('admin.moderation') }}" class="btn-ghost py-1.5">← Queue</a>
    <a href="{{ $item->url }}" target="_blank" class="btn-ghost py-1.5">Open on developer site ↗</a>
@endsection
@section('content')
@if ($item->last_error)<div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">{{ $item->last_error }}</div>@endif
<div class="grid gap-6 xl:grid-cols-[1fr_380px]">
    <div class="space-y-6">
        <div class="flex flex-wrap gap-2">
            <span class="tag tag-{{ $item->state }}">{{ $item->state }}</span>
            @if ($item->is_gone)<span class="tag tag-gone">gone from site</span>@endif
            <span class="tag">source: {{ $item->source->name }}</span>
            <span class="tag">first seen {{ $item->first_seen_at?->format('d.m.Y') }}</span>
            <span class="tag">last seen {{ $item->last_seen_at?->diffForHumans() }}</span>
            @if ($item->missing_count)<span class="tag tag-partial">missing {{ $item->missing_count }}×</span>@endif
        </div>

        @if (! empty($data['images']))
            <div class="flex gap-2 overflow-x-auto">@foreach ($data['images'] as $img)<a href="{{ $img }}" target="_blank"><img src="{{ $img }}" class="h-32 w-48 shrink-0 rounded-lg object-cover" loading="lazy"></a>@endforeach</div>
        @endif

        @if ($item->pending_changes)
            <div class="card border-violet-200 p-4">
                <div class="mb-2 font-bold text-violet-800">Changes waiting for approval</div>
                <table class="tbl"><thead><tr><th>Field</th><th>Was</th><th>Now</th></tr></thead><tbody>
                @foreach ($item->pending_changes as $f => $c)
                    <tr><td class="font-semibold">{{ $f }}</td><td class="text-rose-700">{{ is_array($c['old']) ? count($c['old']) . ' items' : \Illuminate\Support\Str::limit(strip_tags((string) $c['old']), 120) }}</td><td class="text-emerald-700">{{ is_array($c['new']) ? count($c['new']) . ' items' : \Illuminate\Support\Str::limit(strip_tags((string) $c['new']), 120) }}</td></tr>
                @endforeach
                </tbody></table>
                <form method="post" action="{{ route('admin.moderation.apply', $item) }}" class="mt-3">@csrf<button class="btn-primary py-1.5">Apply changes</button></form>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-2.5 font-bold">Extracted data</div>
            <table class="tbl">
                @foreach ($data as $k => $v)
                    @continue($k === 'images')
                    <tr><td class="w-40 font-semibold text-slate-500">{{ $k }}</td>
                        <td>
                            @if ($k === 'units' && is_array($v))
                                <table class="text-xs"><tr class="text-slate-400">@foreach (collect($v)->flatMap(fn ($r) => array_keys($r))->unique() as $col)<th class="pr-3 text-left font-semibold">{{ $col }}</th>@endforeach</tr>
                                @foreach ($v as $row)<tr>@foreach (collect($v)->flatMap(fn ($r) => array_keys($r))->unique() as $col)<td class="pr-3">{{ $row[$col] ?? '' }}</td>@endforeach</tr>@endforeach</table>
                            @elseif ($k === 'description')
                                {!! \Illuminate\Support\Str::limit(strip_tags($v, '<p><br><ul><li>'), 1500) !!}
                            @elseif (is_array($v))
                                {{ implode(' · ', $v) }}
                            @else
                                {{ $v }}
                            @endif
                        </td></tr>
                @endforeach
                <tr><td class="font-semibold text-slate-500">images</td><td>{{ count($data['images'] ?? []) }}</td></tr>
            </table>
        </div>

        @if ($item->changes->isNotEmpty())
            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-2.5 font-bold">History</div>
                <table class="tbl">
                    @foreach ($item->changes as $ch)
                        <tr>
                            <td class="w-36 whitespace-nowrap text-xs text-slate-500">{{ $ch->created_at->format('d.m.Y H:i') }}</td>
                            <td class="w-24"><span class="tag tag-{{ $ch->type }}">{{ $ch->type }}</span></td>
                            <td class="text-xs">
                                @foreach ($ch->diff ?? [] as $f => $c)
                                    <div><b>{{ $f }}</b>: {{ is_array($c['old']) ? '[…]' : \Illuminate\Support\Str::limit(strip_tags((string) $c['old']), 60) }} → {{ is_array($c['new']) ? '[…]' : \Illuminate\Support\Str::limit(strip_tags((string) $c['new']), 60) }}</div>
                                @endforeach
                            </td>
                            <td class="w-20 text-xs">{{ $ch->applied ? 'applied' : '' }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </div>

    <aside class="space-y-4">
        @if ($item->target)
            <div class="card p-4">
                <div class="text-xs font-semibold text-slate-500 uppercase">Linked {{ $item->target_type }}</div>
                <a href="{{ route('admin.' . ($item->target_type === 'project' ? 'projects' : 'properties') . '.edit', $item->target) }}" class="mt-1 block font-bold text-sea-700">#{{ $item->target->id }} {{ $item->target->tr('title') ?? $item->target->tr('name') }}</a>
                <div class="mt-1"><span class="tag tag-{{ $item->target->status }}">{{ $item->target->status }}</span> <span class="tag tag-{{ $item->target->sale_status }}">{{ $item->target->sale_status }}</span></div>
            </div>
        @endif
        <form method="post" action="{{ route('admin.moderation.approve', $item) }}" class="card space-y-3 p-4">
            @csrf
            <div class="font-bold">{{ $item->target ? 'Re-approve / relink' : 'Publish to catalog' }}</div>
            <div><label class="label">Title</label><input name="title" value="{{ $data['title'] ?? '' }}" class="input"></div>
            <div><label class="label">City</label>
                <select name="city_id" class="input"><option value="">—</option>@foreach ($cities as $c)<option value="{{ $c->id }}" @selected($suggest['city_id'] == $c->id)>{{ $c->tr('name', 'en') }}</option>@endforeach</select>
                @unless ($suggest['city_id'])<p class="mt-1 text-xs text-amber-700">City not detected — pick one or add an alias in Cities.</p>@endunless
            </div>
            <div><label class="label">Type</label>
                <select name="property_type_id" class="input"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected($suggest['property_type_id'] == $t->id)>{{ $t->tr('name', 'en') }}</option>@endforeach</select>
            </div>
            <div><label class="label">Developer</label>
                <select name="developer_id" class="input"><option value="">—</option>@foreach ($developers as $d)<option value="{{ $d->id }}" @selected($suggest['developer_id'] == $d->id)>{{ $d->name }}</option>@endforeach</select>
            </div>
            @if ($item->source->entity === 'property')
                <div><label class="label">Project</label>
                    <select name="project_id" class="input"><option value="">{{ ! empty($data['project']) ? 'Auto: «' . $data['project'] . '»' : '—' }}</option>@foreach ($projects as $p)<option value="{{ $p->id }}" @selected($suggest['project_id'] == $p->id)>{{ $p->tr('name') }}</option>@endforeach</select>
                </div>
            @endif
            <label class="flex items-center gap-2 font-semibold"><input type="hidden" name="publish" value="0"><input type="checkbox" name="publish" value="1" checked class="size-4"> Publish immediately</label>
            <button class="btn-primary w-full">Approve{{ $item->state === 'pending' ? ' & next' : '' }}</button>
        </form>
        @if ($item->state !== 'rejected')
            <form method="post" action="{{ route('admin.moderation.reject', $item) }}">@csrf<button class="btn-ghost w-full text-rose-700">Reject (never show again)</button></form>
        @endif
    </aside>
</div>
@endsection
