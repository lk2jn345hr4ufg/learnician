@extends('layouts.app')
@section('canonical', route('home'))
@section('content')
<section class="relative overflow-hidden bg-sea-900">
    <div class="absolute inset-0 opacity-40" style="background: radial-gradient(1200px 500px at 85% -10%, #1597a5 0%, transparent 60%), radial-gradient(800px 400px at 0% 120%, #c98f36 0%, transparent 55%)"></div>
    <div class="container-x relative py-16 sm:py-24">
        <h1 class="max-w-3xl text-3xl font-extrabold tracking-tight text-white sm:text-5xl">{{ __('site.hero_title', ['country' => $market->tr('name')]) }}</h1>
        <p class="mt-4 max-w-2xl text-base text-sea-100 sm:text-lg">{{ __('site.hero_text') }}</p>
        <div class="mt-8 rounded-2xl bg-white p-4 shadow-2xl shadow-black/20 sm:p-5">
            @include('partials.search-form', ['action' => route('properties'), 'compact' => true])
        </div>
    </div>
</section>

<section class="container-x mt-14">
    <div class="flex items-end justify-between gap-4">
        <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.latest') }}</h2>
        <a href="{{ route('properties') }}" class="text-sm font-bold text-sea-700 hover:text-sea-800">{{ __('site.view_all') }} <span class="inline-block rtl:-scale-x-100">→</span></a>
    </div>
    <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        @forelse ($latest as $p)
            @include('partials.property-card', ['p' => $p])
        @empty
            <p class="text-slate-500">{{ __('site.nothing_found') }}</p>
        @endforelse
    </div>
</section>

@if ($cities->isNotEmpty())
<section class="container-x mt-16">
    <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.popular_cities') }}</h2>
    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ($cities as $c)
            <a href="{{ route('city', $c->slugFor()) }}" class="card p-4 transition hover:border-sea-200 hover:bg-sea-50">
                <div class="font-bold text-slate-900">{{ $c->tr('name') }}</div>
                <div class="mt-1 text-xs font-medium text-slate-500">{{ trans_choice('site.properties_count', $c->properties_count) }}</div>
            </a>
        @endforeach
    </div>
</section>
@endif

@if ($developers->isNotEmpty())
<section class="container-x mt-16">
    <div class="flex items-end justify-between gap-4">
        <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.our_developers') }}</h2>
        <a href="{{ route('developers') }}" class="text-sm font-bold text-sea-700 hover:text-sea-800">{{ __('site.view_all') }} <span class="inline-block rtl:-scale-x-100">→</span></a>
    </div>
    <div class="mt-6 flex flex-wrap gap-2">
        @foreach ($developers as $d)
            <a href="{{ $d->url() }}" class="chip border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 hover:border-sea-300 hover:text-sea-800">
                {{ $d->name }} @if ($d->properties_count)<span class="ms-1.5 text-slate-400">{{ $d->properties_count }}</span>@endif
            </a>
        @endforeach
    </div>
</section>
@endif
@endsection
