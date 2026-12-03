@extends('layouts.app')
@section('title', $categoryName ? $categoryName . ' — ' . __('site.business_title') : __('site.business_title'))
@section('content')
<div class="container-x pt-8">
    @php $hub = url(request()->segment(1) . '/' . request()->segment(2) . '/' . request()->segment(3)); @endphp
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $categoryName ?? __('site.business_title') }}</h1>
    @if ($categories->isNotEmpty())
        <div class="mt-5 flex flex-wrap gap-1.5">
            <a href="{{ $hub }}" class="chip {{ $categoryName ? 'bg-white text-slate-600 ring-1 ring-slate-200' : 'bg-sea-600 text-white' }}">{{ __('site.any') }}</a>
            @foreach ($categories as $c)
                <a href="{{ $hub . '/' . $c->category_slug }}" class="chip {{ request()->segment(4) === $c->category_slug ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:ring-sea-300' }}">{{ $c->category }} <span class="ml-1 opacity-60">{{ $c->n }}</span></a>
            @endforeach
        </div>
    @endif
    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($businesses as $b)
            <div class="card p-5">
                <div class="font-bold text-slate-900">{{ $b->name }}</div>
                <div class="text-sm text-slate-500">{{ collect([$b->category, $b->city?->tr('name')])->filter()->join(' · ') }}</div>
                @if ($d = $b->tr('description'))<p class="mt-2 line-clamp-3 text-sm text-slate-600">{{ strip_tags($d) }}</p>@endif
                <div class="mt-3 flex flex-wrap gap-3 text-sm font-semibold">
                    @if ($b->phone)<a href="tel:{{ $b->phone }}" class="text-sea-700">{{ $b->phone }}</a>@endif
                    @if ($b->website)<a href="{{ $b->website }}" target="_blank" rel="noopener nofollow" class="text-sea-700">{{ __('site.website') }} ↗</a>@endif
                </div>
            </div>
        @empty
            <p class="text-slate-500">—</p>
        @endforelse
    </div>
    {{ $businesses->links() }}
</div>
@endsection
