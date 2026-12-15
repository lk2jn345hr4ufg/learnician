@extends('admin.layout')
@section('title', ($record->exists ? 'Edit' : 'New') . ' — ' . $title)
@section('actions')
    <a href="{{ route("admin.{$route}.index") }}" class="btn-ghost py-1.5">← Back</a>
    @if ($record->exists && in_array($route, ['properties', 'projects']) && $record->status === 'published')
        <a href="{{ $route === 'properties' ? url($record->country->code . '/' . $record->country->default_locale . '/property/' . $record->routeSlug()) : url($record->country->code . '/' . $record->country->default_locale . '/project/' . $record->routeSlug()) }}" target="_blank" class="btn-ghost py-1.5">View ↗</a>
    @endif
@endsection
@section('content')
@if ($record->exists && method_exists($record, 'scrapedItem') && $record->scrapedItem)
    <div class="mb-4 rounded-lg bg-sky-50 px-4 py-2.5 text-sky-900">
        Synced by the scraper from <a href="{{ $record->scrapedItem->url }}" target="_blank" class="font-semibold underline">{{ $record->scrapedItem->url }}</a>.
        Price, status and other scraped fields are overwritten on the next change from the developer site.
        <a href="{{ route('admin.moderation.show', $record->scrapedItem) }}" class="font-semibold underline">History</a>
    </div>
@endif
<form method="post" action="{{ $record->exists ? route("admin.{$route}.update", $record) : route("admin.{$route}.store") }}" class="card max-w-4xl p-6">
    @csrf
    @if ($record->exists) @method('put') @endif
    <div class="grid gap-5 md:grid-cols-2">
    @foreach ($fields as $f)
        @php
            $name = $f['name']; $type = $f['type'] ?? 'text'; $label = $f['label'] ?? ucfirst(str_replace('_', ' ', $name));
            $value = old($name, array_key_exists('value', $f) ? $f['value'] : $record->{$name});
            $wide = in_array($type, ['tr', 'tr_textarea', 'textarea', 'lines', 'json', 'html']);
        @endphp
        <div class="{{ $wide ? 'md:col-span-2' : '' }}">
            @if ($type === 'checkbox')
                <label class="flex items-center gap-2 font-semibold"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" name="{{ $name }}" value="1" @checked($value ?? ($record->exists ? false : true)) class="size-4 rounded"> {{ $label }}</label>
            @else
                <label class="label">{{ $label }}</label>
                @switch($type)
                    @case('select')
                        <select name="{{ $name }}" class="input">@foreach ($f['options'] as $v => $l)<option value="{{ $v }}" @selected((string) $value === (string) $v)>{{ $l }}</option>@endforeach</select>
                        @break
                    @case('html')
                        {{-- rich text editor (TinyMCE); "Source code" button for raw HTML --}}
                        <textarea name="{{ $name }}" rows="{{ $f['rows'] ?? 20 }}" class="input font-mono text-xs" data-editor data-upload="{{ route('admin.uploads.image') }}" data-dir="{{ ($record->locale ?? null) === 'he' ? 'rtl' : 'ltr' }}">{{ $value }}</textarea>
                        @break
                    @case('textarea')
                        <textarea name="{{ $name }}" rows="{{ $f['rows'] ?? 5 }}" class="input font-mono text-xs">{{ $value }}</textarea>
                        @break
                    @case('lines')
                        <textarea name="{{ $name }}" rows="{{ $f['rows'] ?? 5 }}" class="input font-mono text-xs">{{ is_array($value) ? implode("\n", $value) : $value }}</textarea>
                        @if ($name === 'images' && is_array($value) && $value)
                            <div class="mt-2 flex flex-wrap gap-1.5">@foreach (array_slice($value, 0, 12) as $img)<img src="{{ $img }}" class="h-14 w-20 rounded object-cover" loading="lazy">@endforeach</div>
                        @endif
                        @break
                    @case('json')
                        <textarea name="{{ $name }}" rows="{{ $f['rows'] ?? 8 }}" class="input font-mono text-xs">{{ is_array($value) ? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value }}</textarea>
                        @break
                    @case('tr')
                    @case('tr_textarea')
                        <div class="grid gap-2 {{ $type === 'tr' ? 'md:grid-cols-3' : '' }}">
                            @foreach ($locales as $l)
                                <div class="relative">
                                    <span class="absolute top-2 right-2 text-[10px] font-bold text-slate-400 uppercase">{{ $l }}</span>
                                    @if ($type === 'tr')
                                        <input name="{{ $name }}[{{ $l }}]" value="{{ is_array($value) ? ($value[$l] ?? '') : '' }}" class="input pr-8">
                                    @else
                                        <textarea name="{{ $name }}[{{ $l }}]" rows="6" class="input pr-8 text-xs">{{ is_array($value) ? ($value[$l] ?? '') : '' }}</textarea>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @break
                    @case('date')
                        <input type="date" name="{{ $name }}" value="{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value }}" class="input">
                        @break
                    @default
                        <input type="{{ $type === 'number' ? 'number' : 'text' }}" step="any" name="{{ $name }}" value="{{ is_array($value) ? '' : $value }}" class="input">
                @endswitch
                @if (! empty($f['help']))<p class="mt-1 text-xs text-slate-400">{{ $f['help'] }}</p>@endif
            @endif
        </div>
    @endforeach
    </div>
    <div class="mt-6 flex items-center gap-3 border-t border-slate-100 pt-5">
        <button class="btn-primary">Save</button>
    </div>
</form>
@if ($record->exists)
    <form method="post" action="{{ route("admin.{$route}.destroy", $record) }}" class="mt-4" onsubmit="return confirm('Delete permanently?')">
        @csrf @method('delete')
        <button class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
    </form>
@endif
@endsection
