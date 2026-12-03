@extends('admin.layout')
@section('title', $redirect->exists ? 'Edit redirect' : 'New redirect')
@section('actions')<a href="{{ route('admin.redirects.index') }}" class="btn-ghost py-1.5">← Back</a>@endsection
@section('content')
<form method="post" action="{{ $redirect->exists ? route('admin.redirects.update', $redirect) : route('admin.redirects.store') }}" class="card max-w-3xl space-y-5 p-6">
    @csrf @if ($redirect->exists) @method('put') @endif
    <div>
        <label class="label">From (old URL path)</label>
        <input name="from_path" value="{{ old('from_path', $redirect->from_path) }}" required class="input font-mono" placeholder="/en/articles/old-page">
        <p class="mt-1 text-xs text-slate-400">Full URLs are fine too — only the path is used. Query strings are ignored when matching.</p>
    </div>
    <div>
        <label class="label">To</label>
        <input name="to_url" value="{{ old('to_url', $redirect->to_url) }}" required class="input font-mono" placeholder="/cyprus/en/blog  or  https://other-site.com/page">
    </div>
    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <label class="label">Match</label>
            <select name="match_type" class="input">
                <option value="exact" @selected(old('match_type', $redirect->match_type) === 'exact')>Exact path</option>
                <option value="prefix" @selected(old('match_type', $redirect->match_type) === 'prefix')>Path and everything under it (/old/*)</option>
                <option value="regex" @selected(old('match_type', $redirect->match_type) === 'regex')>Regular expression</option>
            </select>
        </div>
        <div>
            <label class="label">Code</label>
            <select name="status" class="input">
                @foreach ([301 => '301 — moved permanently (SEO)', 302 => '302 — temporary', 307 => '307 — temporary (keep method)', 308 => '308 — permanent (keep method)'] as $c => $l)
                    <option value="{{ $c }}" @selected((int) old('status', $redirect->status) === $c)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
        <b>Prefix:</b> from <code>/old-blog/*</code> to <code>/cyprus/en/blog/$1</code> sends <code>/old-blog/my-post</code> → <code>/cyprus/en/blog/my-post</code> (without <code>$1</code> everything goes to one page).<br>
        <b>Regex:</b> from <code>#^/property/(\d+)$#</code> to <code>/cyprus/en/property/$1</code>.
    </div>
    <div><label class="label">Note</label><input name="note" value="{{ old('note', $redirect->note) }}" class="input"></div>
    <div class="flex flex-wrap gap-5">
        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="preserve_query" value="1" @checked(old('preserve_query', $redirect->preserve_query)) class="size-4"> Keep query string (?utm=…)</label>
        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $redirect->is_active ?? true)) class="size-4"> Active</label>
    </div>
    @if ($redirect->exists)<p class="text-xs text-slate-500">Used {{ $redirect->hits }} times{{ $redirect->last_hit_at ? ', last ' . $redirect->last_hit_at->diffForHumans() : '' }}.</p>@endif
    <button class="btn-primary">Save</button>
</form>
@endsection
