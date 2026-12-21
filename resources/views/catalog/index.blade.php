@extends('layouts.app')
@php
    $heading = match (true) {
        $currentType && $currentCity => __('site.h1_type_city', ['type' => $currentType->tr('name'), 'city' => $currentCity->tr('name'), 'in' => \App\Support\Meta::inForm($currentCity), 'country' => $market->tr('name')]),
        (bool) $currentType => __('site.h1_type', ['type' => $currentType->tr('name'), 'in' => \App\Support\Meta::inForm($market)]),
        (bool) $currentCity => __('site.h1_city', ['city' => $currentCity->tr('name'), 'country' => $market->tr('name')]),
        default => __('site.properties_all'),
    };
    $canonical = match (true) {
        $currentType && $currentCity => route('properties.type.city', [$currentType->slugFor(), $currentCity->slugFor()]),
        (bool) $currentType => route('properties.type', $currentType->slugFor()),
        (bool) $currentCity && request()->routeIs('city') => route('city', $currentCity->slugFor()),
        default => route('properties'),
    };
    if ($properties->currentPage() > 1) { $canonical .= '?page=' . $properties->currentPage(); }
    $action = url()->current();
@endphp
@section('title', $heading . ' — ' . $market->tr('name'))
@section('canonical', $canonical)
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => array_filter([
        __('site.nav.properties') => route('properties'),
        ($currentType?->tr('name') ?? '') => $currentType && $currentCity ? route('properties.type', $currentType->slugFor()) : null,
        ($currentCity?->tr('name') ?? '') => null,
    ], fn ($v, $k) => $k !== '', ARRAY_FILTER_USE_BOTH)])
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $heading }}</h1>
    <p class="mt-1 text-sm font-medium text-slate-500">{{ __('site.found', ['count' => $properties->total()]) }}</p>

    @if ($currentCity && $currentCity->tr('seo_text') && $properties->currentPage() === 1)
        <div class="prose-lite mt-4 max-w-3xl text-sm text-slate-600">{!! $currentCity->tr('seo_text') !!}</div>
    @endif

    <div class="mt-6 grid gap-8 lg:grid-cols-[280px_1fr]">
        <aside class="lg:sticky lg:top-24 lg:self-start">
            <div class="card p-4">
                @include('partials.search-form', ['action' => $action, 'filters' => $filters])
                @if (count(request()->query()))
                    <a href="{{ $action }}" class="mt-3 block text-center text-xs font-semibold text-slate-500 hover:text-slate-800">{{ __('site.reset') }}</a>
                @endif
            </div>
            <div class="mt-4 hidden flex-wrap gap-1.5 lg:flex">
                @foreach ($types as $t)
                    <a href="{{ $currentCity ? route('properties.type.city', [$t->slugFor(), $currentCity->slugFor()]) : route('properties.type', $t->slugFor()) }}" class="chip {{ $currentType?->id === $t->id ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:ring-sea-300' }}">{{ $t->tr('name') }}</a>
                @endforeach
            </div>
        </aside>
        <div>
            @if ($properties->isEmpty())
                <div class="card grid place-items-center p-12 text-center text-slate-500">{{ __('site.nothing_found') }}</div>
            @else
                <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($properties as $p)
                        @include('partials.property-card', ['p' => $p])
                    @endforeach
                </div>
                {{ $properties->links() }}
            @endif
        </div>
    </div>

    @if (! empty($combos))
        <section class="mt-16">
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900">
                @if ($currentType) {{ __('site.type_in_cities', ['type' => $currentType->tr('name')]) }}
                @elseif ($currentCity) {{ __('site.types_in_city', ['city' => $currentCity->tr('name')]) }}
                @else {{ __('site.by_type_city') }} @endif
            </h2>
            <div class="mt-5 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($combos as $group)
                    <div class="card p-5">
                        <a href="{{ $group['url'] }}" class="flex items-baseline justify-between font-bold text-slate-900 hover:text-sea-700">
                            {{ $group['type']->tr('name') }} <span class="text-xs font-semibold text-slate-400">{{ $group['count'] }}</span>
                        </a>
                        <ul class="mt-3 space-y-1.5 text-sm">
                            @foreach ($group['cities'] as $link)
                                <li>
                                    <a href="{{ $link['url'] }}" class="flex justify-between gap-3 text-slate-600 hover:text-sea-700 {{ $currentCity?->id === $link['city']->id && $currentType?->id === $group['type']->id ? 'font-semibold text-sea-700' : '' }}">
                                        <span>{{ __('site.properties_in', ['type' => $group['type']->tr('name'), 'city' => $link['city']->tr('name')]) }}</span>
                                        <span class="text-slate-400">{{ $link['count'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
