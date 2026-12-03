@extends('admin.layout')
@section('title', $source->exists ? 'Edit source — ' . $source->name : 'New scrape source')
@section('actions')@if ($source->exists)<a href="{{ route('admin.sources.show', $source) }}" class="btn-ghost py-1.5">← Back</a>@endif @endsection
@section('content')
@php $json = fn ($v) => json_encode($v ?: new stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); @endphp
<form method="post" action="{{ $source->exists ? route('admin.sources.update', $source) : route('admin.sources.store') }}" class="grid gap-6 xl:grid-cols-[1fr_420px]">
    @csrf @if ($source->exists) @method('put') @endif
    <div class="card space-y-5 p-6">
        <div class="grid gap-4 md:grid-cols-2">
            <div><label class="label">Name</label><input name="name" value="{{ old('name', $source->name) }}" required class="input"></div>
            <div><label class="label">Developer</label><select name="developer_id" class="input"><option value="">—</option>@foreach ($developers as $d)<option value="{{ $d->id }}" @selected(old('developer_id', $source->developer_id) == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div><label class="label">Website (base URL)</label><input name="base_url" value="{{ old('base_url', $source->base_url) }}" required class="input" placeholder="https://developer.com"></div>
            <div><label class="label">Market</label><select name="country_id" class="input">@foreach ($countries as $c)<option value="{{ $c->id }}" @selected(old('country_id', $source->country_id) == $c->id)>{{ $c->code }}</option>@endforeach</select></div>
            <div><label class="label">Each page is a…</label><select name="entity" class="input"><option value="property" @selected(old('entity', $source->entity) === 'property')>Property / unit (apartment, villa)</option><option value="project" @selected(old('entity', $source->entity) === 'project')>Project / complex</option></select></div>
            <div><label class="label">Language of the site texts</label><select name="default_locale" class="input">@foreach (['en', 'uk', 'ru'] as $l)<option value="{{ $l }}" @selected(old('default_locale', $source->defaults['locale'] ?? 'en') === $l)>{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">Default city (if not detected)</label><select name="default_city_id" class="input"><option value="">—</option>@foreach ($cities as $c)<option value="{{ $c->id }}" @selected(old('default_city_id', $source->defaults['city_id'] ?? null) == $c->id)>{{ $c->tr('name', 'en') }}</option>@endforeach</select></div>
            <div><label class="label">Default type (if not detected)</label><select name="default_type_id" class="input"><option value="">—</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('default_type_id', $source->defaults['property_type_id'] ?? null) == $t->id)>{{ $t->tr('name', 'en') }}</option>@endforeach</select></div>
            <div><label class="label">Run every (hours)</label><input type="number" name="interval_hours" value="{{ old('interval_hours', $source->interval_hours ?? 24) }}" class="input"></div>
            <div><label class="label">Delete from catalog after N runs missing (301 → developer)</label><input type="number" name="missing_threshold" value="{{ old('missing_threshold', $source->missing_threshold ?? 3) }}" class="input"></div>
        </div>
        <div>
            <label class="label">Discovery — how to find listing pages (JSON)</label>
            <textarea name="discovery" rows="7" class="input font-mono text-xs">{{ old('discovery', $json($source->discovery)) }}</textarea>
        </div>
        <div>
            <label class="label">Extraction rules (JSON) — optional, overrides auto-detection</label>
            <textarea name="extraction" rows="14" class="input font-mono text-xs">{{ old('extraction', $json($source->extraction)) }}</textarea>
        </div>
        <div><label class="label">Notes</label><textarea name="notes" rows="2" class="input">{{ old('notes', $source->notes) }}</textarea></div>
        <div class="flex flex-wrap gap-5">
            <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="auto_apply_updates" value="1" @checked(old('auto_apply_updates', $source->auto_apply_updates ?? true)) class="size-4"> Apply price/status updates automatically</label>
            <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $source->is_active)) class="size-4"> Active (run on schedule)</label>
        </div>
        <button class="btn-primary">Save</button>
    </div>
    <aside class="card h-fit space-y-4 p-5 text-xs leading-relaxed text-slate-600">
        <div class="text-sm font-bold text-slate-900">Cheat sheet</div>
        <div><b>Discovery</b>, one of:
<pre class="mt-1 overflow-x-auto rounded bg-slate-50 p-2">{"type": "sitemap",
 "url": "https://site.com/sitemap.xml",
 "include": "/projects/[^/]+/?$",
 "exclude": "/blog/"}</pre>
<pre class="mt-1 overflow-x-auto rounded bg-slate-50 p-2">{"type": "listing",
 "start_urls": ["https://site.com/properties"],
 "link_selector": ".property-card a",
 "next_selector": ".pagination a.next",
 "include": "/property/", "max_pages": 30}</pre>
<pre class="mt-1 overflow-x-auto rounded bg-slate-50 p-2">{"type": "urls", "urls": ["https://…", "https://…"]}</pre>
        <code>include</code>/<code>exclude</code> are regular expressions over the URL.</div>
        <div><b>Extraction</b>: field → CSS selector, or an object. Fields: <code>title description price currency bedrooms bathrooms area_covered area_veranda area_plot floor city address type images sale_status construction_status completion_date lat lng project features distance_to_sea</code>.
<pre class="mt-1 overflow-x-auto rounded bg-slate-50 p-2">{"title": "h1",
 "price": ".price",
 "bedrooms": {"label": "Bedrooms"},
 "area_covered": {"label": ["Covered area", "Internal"]},
 "images": {"selector": ".gallery img",
            "attr": "data-src|src"},
 "sale_status": {"selector": ".status",
   "map": {"sold": "sold", "reserved": "reserved"},
   "default": "available"},
 "project": {"selector": ".breadcrumbs a",
             "regex": "^(.+)$"},
 "city": "xpath://li[span='Location']/b"}</pre>
        Options: <code>selector</code>, <code>attr</code> (a|b fallbacks), <code>regex</code> (group 1), <code>label</code> (finds “Label: value”), <code>map</code>, <code>default</code>, <code>value</code> (constant), <code>multiple</code>, <code>type</code> (text/number/int/html/url/date/list).
        Without rules the scraper uses schema.org JSON-LD, OpenGraph and common labels — press <b>Test</b> to see what it gets.</div>
    </aside>
</form>
@endsection
