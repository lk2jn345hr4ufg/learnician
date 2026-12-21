@extends('admin.layout')
@section('title', 'AI descriptions')
@section('content')
@php
    $models = config('ai.models');
    $current = config('ai.gemini.model');
    $isCustom = ! array_key_exists($current, $models);
@endphp
<form method="post" action="{{ route('admin.ai.settings') }}" class="card mb-4 p-5">
    @csrf
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold">Gemini settings</h2>
        @if ($enabled)<span class="tag">connected</span>@else<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">no API key</span>@endif
    </div>
    <div class="mt-4 grid gap-4 md:grid-cols-2">
        <div>
            <label class="label">API key</label>
            <input name="key" type="text" autocomplete="off" spellcheck="false" value="{{ old('key', config('ai.gemini.key')) }}" class="input font-mono" placeholder="AIza…">
            <p class="mt-1 text-xs text-slate-500">
                Get it at <a href="https://aistudio.google.com/apikey" target="_blank" class="underline">aistudio.google.com/apikey</a>. Stored encrypted in the database; clear the field and save to remove it.
                @if ($keyFromEnv) Currently taken from <code>.env</code>; a key saved here takes priority. @endif
            </p>
        </div>
        <div>
            <label class="label">Model</label>
            <select name="model" class="input" id="ai-model">
                @foreach ($models as $id => $m)
                    <option value="{{ $id }}" @selected($current === $id)>{{ $m['label'] }} — ${{ number_format($m['in'], 2) }} / ${{ number_format($m['out'], 2) }} per 1M tokens</option>
                @endforeach
                <option value="_custom" @selected($isCustom)>Other model ID…</option>
            </select>
            <div id="ai-custom" class="mt-2 grid grid-cols-3 gap-2 {{ $isCustom ? '' : 'hidden' }}">
                <input name="custom_model" value="{{ old('custom_model', $isCustom ? $current : '') }}" class="input col-span-3 font-mono" placeholder="gemini-…" list="ai-available">
                <input name="price_input" value="{{ old('price_input', config('ai.gemini.price_input')) }}" class="input" placeholder="$ in / 1M">
                <input name="price_output" value="{{ old('price_output', config('ai.gemini.price_output')) }}" class="input" placeholder="$ out / 1M">
                <span class="self-center text-xs text-slate-400">prices for the cost estimate</span>
            </div>
            @error('custom_model')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            @if ($available = session('available_models'))
                <datalist id="ai-available">@foreach ($available as $m)<option value="{{ $m }}">@endforeach</datalist>
                <p class="mt-1 text-xs text-slate-500">Available with your key: {{ implode(', ', $available) }}</p>
            @endif
        </div>
        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="label">Requests / minute</label>
                <input name="rpm" type="number" min="1" max="2000" value="{{ old('rpm', config('ai.gemini.rpm')) }}" class="input" title="Free tier: 10 or less; paid keys: 60+">
            </div>
            <div>
                <label class="label">Batch size</label>
                <input name="batch" type="number" min="1" max="500" value="{{ old('batch', config('ai.batch')) }}" class="input">
            </div>
            <div>
                <label class="label">Creativity (temperature)</label>
                <input name="temperature" type="number" step="0.1" min="0" max="2" value="{{ old('temperature', config('ai.gemini.temperature')) }}" class="input">
            </div>
        </div>
        <div class="flex items-end">
            <label class="flex items-center gap-2 font-semibold"><input type="hidden" name="auto" value="0"><input type="checkbox" name="auto" value="1" @checked(config('ai.auto')) class="size-4 rounded"> Rewrite new/changed descriptions automatically every hour</label>
        </div>
    </div>
    <div class="mt-4 flex flex-wrap gap-2">
        <button class="btn-primary">Save settings</button>
        <button class="btn-ghost" formaction="{{ route('admin.ai.check') }}" @disabled(! $enabled)>Check key &amp; list models</button>
    </div>
</form>
<script>
    document.getElementById('ai-model').addEventListener('change', e => document.getElementById('ai-custom').classList.toggle('hidden', e.target.value !== '_custom'));
</script>

@if ($queue['jobs'] || $queue['failed'] || $queue['batch_running'])
    <div class="card mb-4 p-5 {{ $queue['stalled'] ? 'border-amber-300 bg-amber-50' : '' }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold">Queue</h2>
                @if ($queue['batch_running'] && ! $queue['jobs'])
                    <div class="mt-1 text-sm font-semibold text-slate-700">A "Run now" batch is being processed…</div>
                @endif
                @if ($queue['jobs'])
                    <div class="mt-1 text-2xl font-extrabold">{{ $queue['listings'] }} <span class="text-base font-semibold text-slate-500">listings waiting ({{ $queue['jobs'] }} jobs{{ $queue['running'] ? ', ' . $queue['running'] . ' running now' : '' }})</span></div>
                    <div class="text-sm text-slate-500">
                        ≈ {{ max(1, (int) ceil($queue['listings'] / 5)) }} min left at ~5 per minute
                        @if ($queue['last_activity']) · last rewrite {{ $queue['last_activity']->diffForHumans() }} @endif
                    </div>
                @endif
                @if ($queue['stalled'])
                    <p class="mt-2 text-sm font-semibold text-amber-800">
                        Nothing is being processed — the cron isn't running the queue. Check that the hosting cron runs every minute:
                        <code class="font-normal">cd ~/learnician && /usr/local/php84/bin/php artisan schedule:run</code>,
                        or press "Process now".
                    </p>
                @endif
                @if ($queue['failed'])
                    <p class="mt-2 text-sm text-red-700">{{ $queue['failed'] }} failed job(s), {{ $queue['failed_listings'] }} listings. {{ \Illuminate\Support\Str::limit($queue['last_error'], 200) }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($queue['jobs'])
                    <form method="post" action="{{ route('admin.ai.work') }}">@csrf<button class="btn-primary">Process now</button></form>
                @endif
                @if ($queue['jobs'] || $queue['batch_running'])
                    <form method="post" action="{{ route('admin.ai.stop') }}">@csrf<button class="btn-danger">■ Stop</button></form>
                @endif
                @if ($queue['failed'])
                    <form method="post" action="{{ route('admin.ai.failed') }}">@csrf<button name="action" value="retry" class="btn-ghost">Retry failed</button></form>
                    <form method="post" action="{{ route('admin.ai.failed') }}">@csrf<button name="action" value="clear" class="btn-ghost">Clear failed</button></form>
                @endif
            </div>
        </div>
        @if ($queue['jobs'] || $queue['batch_running'])
            <script>setTimeout(() => location.reload(), 20000);</script>
            <p class="mt-2 text-xs text-slate-400">This page refreshes every 20 s while the queue is not empty.</p>
        @endif
    </div>
@endif

<div class="grid gap-4 md:grid-cols-3">
    @foreach (['project' => 'Projects', 'property' => 'Properties'] as $k => $label)
        <div class="card p-5">
            <div class="text-xs font-semibold text-slate-500 uppercase">{{ $label }} with a description</div>
            <div class="mt-1 text-2xl font-extrabold">{{ $stats[$k]['rewritten'] }} <span class="text-base font-semibold text-slate-400">/ {{ $stats[$k]['total'] }} rewritten</span></div>
            <div class="mt-1 text-sm text-slate-500">
                Waiting: <b>{{ $pending[$k] ?? 0 }}</b>
                @if ($stats[$k]['locked'])
                    · locked by hand: {{ $stats[$k]['locked'] }}
                @endif
            </div>
        </div>
    @endforeach
    <div class="card p-5">
        <div class="text-xs font-semibold text-slate-500 uppercase">Last 30 days · {{ config('ai.gemini.model') }}</div>
        <div class="mt-1 text-2xl font-extrabold">${{ number_format($usage['cost'], 4) }}</div>
        <div class="mt-1 text-sm text-slate-500">
            {{ $usage['calls'] }} calls
            @if ($usage['errors'])
                , <span class="text-red-600">{{ $usage['errors'] }} errors</span>
            @endif
            · {{ number_format($usage['in']) }} + {{ number_format($usage['out']) }} tokens
            @if ($avgCost)
                <br>≈ ${{ number_format($avgCost, 5) }} per listing
            @endif
        </div>
    </div>
</div>

<div class="mt-4 grid gap-4 md:grid-cols-2">
    <form method="post" action="{{ route('admin.ai.run') }}" class="card p-5">
        @csrf
        <h2 class="font-bold">Rewrite a batch</h2>
        <p class="mt-1 text-sm text-slate-500">
            Up to {{ config('ai.batch') }} published listings whose original is new or has changed — projects first.
            Units of a project use the project's text, so they cost nothing.
            Automatic hourly runs: <b>{{ config('ai.auto') ? 'on' : 'off' }}</b> (settings above).
        </p>
        <div class="mt-3 flex gap-2">
            <select name="type" class="input w-auto"><option value="all">Projects + properties</option><option value="project">Projects</option><option value="property">Properties</option></select>
            <button class="btn-primary" @disabled(! $enabled)>Run now</button>
        </div>
    </form>
    <form method="post" action="{{ route('admin.ai.one') }}" class="card p-5">
        @csrf
        <h2 class="font-bold">Try one listing</h2>
        <p class="mt-1 text-sm text-slate-500">Site or admin URL of a property/project, or <code>project:12</code>. Rewrites it now, even if it was done before.</p>
        <div class="mt-3 flex gap-2">
            <input name="ref" value="{{ old('ref') }}" class="input" placeholder="{{ config('app.url') }}/cyprus/en/project/12-…">
            <button class="btn-primary" @disabled(! $enabled)>Rewrite</button>
        </div>
        @error('ref')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
    </form>
</div>

<form method="post" action="{{ route('admin.ai.run') }}" class="card mt-4 p-5">
    @csrf
    <h2 class="font-bold">Rewrite all listings of a developer / agency</h2>
    <p class="mt-1 text-sm text-slate-500">
        Every published listing of the chosen company (units that repeat the project's text use the project's rewrite).
        Runs in the background through the cron, about 5 listings a minute; hand-edited ("Locked") texts are never touched.
    </p>
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <select name="developer_id" class="input w-auto min-w-72" required>
            <option value="">— choose —</option>
            @foreach ($developers as $d)
                <option value="{{ $d->id }}">{{ $d->name }}{{ $d->isAgency() ? ' (agency)' : '' }} — {{ $d->projects_done_count + $d->properties_done_count }} / {{ $d->projects_count + $d->properties_count }} rewritten</option>
            @endforeach
        </select>
        <select name="type" class="input w-auto"><option value="all">Projects + properties</option><option value="project">Projects</option><option value="property">Properties</option></select>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="force" value="1" class="size-4 rounded"> also redo already rewritten</label>
        <button class="btn-primary" @disabled(! $enabled)>Queue</button>
    </div>
</form>

@if ($pv = session('preview'))
    <div class="card mt-4 p-5">
        <h2 class="font-bold">Result @if (! empty($pv['url']))<a href="{{ $pv['url'] }}" target="_blank" class="ms-2 text-sm font-semibold text-sea-700">open on the site ↗</a>@endif</h2>
        <div class="mt-3 grid gap-4 lg:grid-cols-2">
            <div><div class="mb-1 text-xs font-semibold text-slate-500 uppercase">Original</div><div class="prose-lite max-h-96 overflow-auto rounded-lg bg-slate-50 p-3 text-sm">{!! \App\Support\HtmlSanitizer::clean($pv['original']) !!}</div></div>
            @foreach ($pv['texts'] as $l => $t)
                <div @if ($l === 'he') dir="rtl" @endif><div class="mb-1 text-xs font-semibold text-slate-500 uppercase">{{ $l }}</div><div class="prose-lite max-h-96 overflow-auto rounded-lg bg-white p-3 text-sm ring-1 ring-slate-200">{!! $t !!}</div></div>
            @endforeach
        </div>
    </div>
@endif

<div class="card mt-4 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th class="px-4 py-2">When</th><th>Listing</th><th>On site</th><th>Status</th><th>Tokens</th><th class="pr-4">Cost</th></tr></thead>
        <tbody>
        @forelse ($log as $r)
            <tr class="border-t border-slate-100">
                <td class="px-4 py-2 whitespace-nowrap text-slate-500">{{ $r->created_at?->diffForHumans() }}</td>
                <td>
                    @if ($r->subject)
                        <a href="{{ route('admin.' . ($r->subject_type === 'project' ? 'projects' : 'properties') . '.edit', $r->subject_id) }}" class="font-semibold">{{ \Illuminate\Support\Str::limit($r->subject->tr('name') ?? $r->subject->tr('title'), 60) }}</a>
                    @else <span class="muted">{{ $r->subject_type }}:{{ $r->subject_id }}</span> @endif
                </td>
                <td class="whitespace-nowrap">
                    @if ($r->subject && $r->subject->publicUrl())
                        @foreach ((array) $r->subject->country->locales as $l)
                            <a href="{{ $r->subject->publicUrl($l) }}" target="_blank" class="me-1.5 font-semibold text-sea-700 uppercase hover:underline" title="Open the page in {{ strtoupper($l) }}">{{ $l }}</a>
                        @endforeach
                        <span class="text-slate-300">↗</span>
                    @elseif ($r->subject)
                        <span class="text-xs text-slate-400">not published</span>
                    @endif
                </td>
                <td>@if ($r->status === 'ok')<span class="text-emerald-700">ok</span>@else<span class="text-red-600" title="{{ $r->error }}">error: {{ \Illuminate\Support\Str::limit($r->error, 70) }}</span>@endif</td>
                <td class="whitespace-nowrap">{{ $r->input_tokens }} + {{ $r->output_tokens }}</td>
                <td class="pr-4">${{ number_format($r->cost(), 5) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Nothing rewritten yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
