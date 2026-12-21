@extends('admin.layout')
@section('title', 'Meta tags')
@section('content')
@php $names = ['en' => 'English', 'uk' => 'Українська', 'ru' => 'Русский', 'he' => 'עברית']; @endphp

<div class="mb-4 flex flex-wrap gap-2">
    @foreach ($types as $key => $t)
        <a href="{{ route('admin.meta.index', ['type' => $key]) }}" class="rounded-lg px-3 py-1.5 font-semibold {{ $type === $key ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">
            {{ $t['label'] }}@if (in_array($key, $customized)) <span class="ml-1 opacity-60" title="Customized">✎</span>@endif
        </a>
    @endforeach
</div>

<div class="card mb-4 p-4 text-slate-600">
    <div class="font-semibold text-slate-800">{{ $types[$type]['label'] }} <span class="ml-2 font-mono text-xs font-normal text-slate-400">{{ $types[$type]['example'] }}</span></div>
    <div class="mt-2 flex flex-wrap gap-1.5">
        @foreach ($types[$type]['vars'] as $v)
            <code class="cursor-pointer rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700 hover:bg-sea-100" data-insert="{{ '{' . $v . '}' }}" title="Click to insert">{{ '{' . $v . '}' }}</code>
        @endforeach
    </div>
    <p class="mt-3 text-xs leading-relaxed">
        <b>[ … ]</b> — optional part: hidden when a placeholder inside is empty (e.g. <code>[ from {min_price}]</code> disappears when there are no prices).
        In titles it is also hidden when the city/type is already in the listing's own name.
        <b>{city_in}</b> / <b>{country_in}</b> = "in Paphos" / "у Пафосі" / "в Пафосе" (set per city in Catalog → Cities).
        <b>*_text</b> = number with the right word form ("3 bedrooms", "3 спальни", "5 спален").
        " | {{ config('seo.site') }}" is added automatically when the title is short enough; page 2+ gets "— page N".
        <br>An empty field uses the default shown in grey. A listing's own meta title/description (on its edit form) overrides the template.
    </p>
</div>

<form method="post" action="{{ route('admin.meta.update', $type) }}" class="space-y-4">
    @csrf
    @foreach ($rows as $l => $row)
        <div class="card p-5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-bold text-slate-900">{{ $names[$l] }}</h2>
                @if ($row['title'] !== '' || $row['description'] !== '')<span class="tag">customized</span>@else<span class="text-xs text-slate-400">default</span>@endif
            </div>
            <label class="label">Title</label>
            <input name="templates[{{ $l }}][title]" value="{{ old("templates.$l.title", $row['title']) }}" placeholder="{{ $row['default']['title'] }}" class="input font-mono text-xs" data-meta-field>
            <label class="label mt-3">Description</label>
            <textarea name="templates[{{ $l }}][description]" rows="3" placeholder="{{ $row['default']['description'] }}" class="input font-mono text-xs" data-meta-field>{{ old("templates.$l.description", $row['description']) }}</textarea>

            @if ($row['preview'])
                {{-- Google-style snippet of a real page --}}
                <div class="mt-4 rounded-lg border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">{{ parse_url(config('app.url'), PHP_URL_HOST) }}{{ $row['preview']['url'] }}</div>
                    <div class="mt-0.5 text-lg leading-snug text-[#1a0dab]">{{ $row['preview']['title'] }}</div>
                    <div class="mt-1 text-sm leading-relaxed text-slate-600">{{ $row['preview']['description'] }}</div>
                    @php $tl = mb_strlen($row['preview']['title']); $dl = mb_strlen($row['preview']['description']); @endphp
                    <div class="mt-2 text-xs {{ $tl > 70 ? 'text-amber-600' : 'text-slate-400' }}">Title {{ $tl }} chars (≈60–70 shown) · Description {{ $dl }} chars (≤160)</div>
                </div>
                <p class="mt-1 text-xs text-slate-400">Example on saved templates — save to refresh.</p>
            @else
                <p class="mt-3 text-xs text-slate-400">No published page of this type in this language yet, so no example.</p>
            @endif
        </div>
    @endforeach
    <div class="flex gap-2">
        <button class="btn-primary">Save</button>
        <span class="self-center text-xs text-slate-400">Clear both fields of a language to go back to the default.</span>
    </div>
</form>

<script>
    // Click a placeholder → insert it into the last focused field.
    (() => {
        let last = null;
        document.querySelectorAll('[data-meta-field]').forEach(f => f.addEventListener('focus', () => last = f));
        document.querySelectorAll('[data-insert]').forEach(c => c.addEventListener('click', () => {
            if (!last) return;
            const t = c.dataset.insert, s = last.selectionStart ?? last.value.length, e = last.selectionEnd ?? s;
            last.value = last.value.slice(0, s) + t + last.value.slice(e);
            last.focus(); last.setSelectionRange(s + t.length, s + t.length);
        }));
    })();
</script>
@endsection
