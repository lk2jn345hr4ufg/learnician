@php
    $pending = \App\Models\ScrapedItem::where('state', 'pending')->where('is_gone', false)->count();
    $newLeads = \App\Models\Lead::where('is_handled', false)->count();
    $new404 = rescue(fn () => \App\Models\NotFoundLog::where('is_ignored', false)->where('last_seen_at', '>', now()->subDays(7))->count(), 0, false);
    $menu = [
        'Scraper' => [
            ['admin.moderation', 'Moderation', $pending],
            ['admin.changes', 'Change log', null],
            ['admin.sources.index', 'Sources', null],
        ],
        'Catalog' => [
            ['admin.properties.index', 'Properties', null],
            ['admin.projects.index', 'Projects', null],
            ['admin.ai.index', 'AI descriptions', null],
            ['admin.developers.index', 'Developers', null],
            ['admin.cities.index', 'Cities', null],
        ],
        'Content' => [
            ['admin.posts.index', 'Blog', null],
            ['admin.pages.index', 'Pages', null],
            ['admin.leads', 'Requests', $newLeads],
        ],
        'SEO' => [
            ['admin.meta.index', 'Meta tags', null],
            ['admin.redirects.index', 'Redirects', $new404],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Admin') — {{ config('app.brand') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (request()->routeIs('admin.posts.*', 'admin.pages.*'))
        @vite('resources/js/admin-editor.js')
    @endif
</head>
<body class="bg-slate-50 font-sans text-sm text-slate-800">
<div class="flex min-h-screen">
    <aside class="hidden w-56 shrink-0 border-r border-slate-200 bg-white md:block">
        <a href="{{ route('admin.moderation') }}" class="flex h-14 items-center gap-2 px-5 font-extrabold text-sea-900"><span class="grid size-7 place-items-center rounded-md bg-sea-600 text-white">L</span> Admin</a>
        <nav class="px-3 pb-6">
            @foreach ($menu as $group => $items)
                <div class="mt-4 mb-1 px-2 text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $group }}</div>
                @foreach ($items as [$r, $label, $badge])
                    <a href="{{ route($r) }}" class="flex items-center justify-between rounded-lg px-2 py-1.5 font-semibold {{ request()->routeIs(str_replace('.index', '', $r) . '*') ? 'bg-sea-50 text-sea-800' : 'text-slate-600 hover:bg-slate-50' }}">
                        {{ $label }} @if ($badge)<span class="rounded-full bg-amber-100 px-1.5 text-[11px] text-amber-800">{{ $badge }}</span>@endif
                    </a>
                @endforeach
            @endforeach
            <div class="mt-6 border-t border-slate-100 pt-4">
                <a href="{{ url('/') }}" target="_blank" class="block rounded-lg px-2 py-1.5 font-semibold text-slate-600 hover:bg-slate-50">View site ↗</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="w-full rounded-lg px-2 py-1.5 text-left font-semibold text-slate-600 hover:bg-slate-50">Log out</button></form>
            </div>
        </nav>
    </aside>
    <div class="min-w-0 flex-1">
        <header class="flex h-14 items-center gap-3 border-b border-slate-200 bg-white px-6">
            <h1 class="truncate text-base font-bold">@yield('title')</h1>
            <div class="ml-auto flex items-center gap-2">@yield('actions')</div>
        </header>
        <main class="p-6">
            @if (session('ok'))<div class="mb-4 rounded-lg bg-emerald-50 px-4 py-2.5 font-semibold text-emerald-800">{{ session('ok') }}</div>@endif
            @if (session('error'))<div class="mb-4 rounded-lg bg-red-50 px-4 py-2.5 font-semibold text-red-800">{{ session('error') }}</div>@endif
            @if ($errors->any())<div class="mb-4 rounded-lg bg-rose-50 px-4 py-2.5 text-rose-800">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
