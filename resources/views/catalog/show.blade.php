@extends('layouts.app')
@php
    /** @var \App\Models\Property $property */
    $p = $property;
    $title = $p->tr('title');
    $images = $p->images ?? [];
    $facts = array_filter([
        __('site.type') => $p->type?->tr('name'),
        __('site.city') => $p->city?->tr('name'),
        __('site.bedrooms') => $p->bedrooms,
        __('site.bathrooms') => $p->bathrooms,
        __('site.area') => $p->area_covered ? num($p->area_covered) . ' ' . __('site.sqm') : null,
        __('site.veranda') => $p->area_veranda ? num($p->area_veranda) . ' ' . __('site.sqm') : null,
        __('site.plot') => $p->area_plot ? num($p->area_plot) . ' ' . __('site.sqm') : null,
        __('site.floor') => $p->floor,
        __('site.to_sea') => $p->distance_to_sea ? number_format($p->distance_to_sea) . ' ' . __('site.m') : null,
        __('site.construction') => $p->construction_status ? __('site.status.' . $p->construction_status) : null,
        __('site.completion') => $p->completion_date?->translatedFormat('F Y'),
        __('site.address') => $p->address,
    ], fn ($v) => $v !== null && $v !== '');
    $mapUrl = $p->map_url ?: ($p->lat && $p->lng ? "https://www.google.com/maps/dir/?api=1&destination={$p->lat},{$p->lng}" : null);
@endphp
@section('title', $title)
@section('canonical', route('property', $p->routeSlug()))
@section('og_image', $images[0] ?? '')
@section('og_type', 'product')
@section('robots')
    @if ($p->isOffMarket())<meta name="robots" content="noindex,follow">@endif
@endsection
@push('head')
{!! \App\Support\JsonLd::script([
    '@type' => 'Product', 'name' => $title, 'url' => route('property', $p->routeSlug()),
    'image' => array_slice($images, 0, 5), 'description' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $p->descriptionHtml())), 5000),
    'category' => $p->type?->tr('name'),
    'brand' => $p->developer ? ['@type' => 'Organization', 'name' => $p->developer->name] : null,
    'offers' => $p->price ? ['@type' => 'Offer', 'price' => (float) $p->price, 'priceCurrency' => $p->currency ?: 'EUR',
        'url' => route('property', $p->routeSlug()),
        'availability' => in_array($p->sale_status, ['sold', 'off_market']) ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock'] : null,
]) !!}
@endpush
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => array_filter([
        __('site.nav.properties') => route('properties'),
        ($p->type?->tr('name') ?? '') => $p->type ? route('properties.type', $p->type->slugFor()) : null,
        ($p->city?->tr('name') ?? '') => $p->type && $p->city ? route('properties.type.city', [$p->type->slugFor(), $p->city->slugFor()]) : null,
    ], fn ($v, $k) => $k !== '', ARRAY_FILTER_USE_BOTH)])

    @if ($p->isOffMarket())
        <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800">{{ __('site.off_market_banner') }}</div>
    @endif

    <div class="grid gap-8 lg:grid-cols-[1fr_360px]">
        <div class="min-w-0">
            @include('partials.gallery', ['images' => $images, 'alt' => $title])

            <div class="mt-6">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="chip tag-{{ $p->sale_status }}">{{ __('site.status.' . $p->sale_status) }}</span>
                    @if ($p->project)<a href="{{ route('project', $p->project->routeSlug()) }}" class="chip bg-sea-50 text-sea-800 hover:bg-sea-100">{{ $p->project->tr('name') }}</a>@endif
                </div>
                <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">{{ $title }}</h1>
                <div class="mt-2 text-3xl font-extrabold text-sea-700">{{ money($p->price, $p->currency) }}</div>
            </div>

            <dl class="mt-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 sm:grid-cols-3">
                @foreach ($facts as $label => $value)
                    <div class="bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt><dd class="mt-1 font-bold text-slate-900">{{ $value }}</dd></div>
                @endforeach
                @for ($i = 0; $i < (3 - count($facts) % 3) % 3; $i++)<div class="hidden bg-white sm:block"></div>@endfor
            </dl>

            @if ($desc = $p->descriptionHtml())
                <section class="mt-8">
                    <h2 class="text-xl font-bold text-slate-900">{{ __('site.description') }}</h2>
                    <div class="prose-lite mt-3 text-slate-700">{!! $desc !!}</div>
                </section>
            @endif

            @if ($p->features)
                <section class="mt-8">
                    <h2 class="text-xl font-bold text-slate-900">{{ __('site.features') }}</h2>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach ($p->features as $f)<li class="flex gap-2 text-sm text-slate-700"><span class="text-sea-600">✓</span>{{ $f }}</li>@endforeach
                    </ul>
                </section>
            @endif

            @if ($p->lat && $p->lng)
                <section class="mt-8">
                    <h2 class="text-xl font-bold text-slate-900">{{ __('site.location') }}</h2>
                    <iframe class="mt-3 aspect-[16/9] w-full rounded-2xl border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                        src="https://maps.google.com/maps?q={{ $p->lat }},{{ $p->lng }}&z=14&output=embed"></iframe>
                </section>
            @endif
        </div>

        <aside class="space-y-5 lg:sticky lg:top-24 lg:self-start">
            @if ($costs)
                <div class="card p-5">
                    <h3 class="font-bold text-slate-900">{{ __('site.costs') }}</h3>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($costs as $c)
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-600">{{ $c['label'] }} <span class="text-slate-400" dir="ltr">{{ $c['note'] }}</span></dt>
                                <dd class="font-semibold text-slate-900" dir="ltr">{{ is_array($c['amount']) ? money($c['amount'][0]) . '–' . money($c['amount'][1]) : ($c['amount'] > 0 ? money($c['amount']) : '€0') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <p class="mt-3 text-xs text-slate-400">{{ __('site.costs_note') }}</p>
                </div>
            @endif

            @include('partials.lead-form', ['subject' => $p, 'title' => $title])

            @if ($p->developer)
                <div class="card p-5">
                    <div class="text-xs font-semibold text-slate-500 uppercase">{{ __($p->developer->isAgency() ? 'site.agency' : 'site.developer') }}</div>
                    <a href="{{ $p->developer->url() }}" class="mt-1 block text-lg font-bold text-slate-900 hover:text-sea-700">{{ $p->developer->name }}</a>
                    @if ($p->developer->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $p->developer->phone) }}" class="mt-2 block text-sm font-semibold text-sea-700">{{ $p->developer->phone }}</a>@endif
                    <a href="{{ $p->developer->url() }}" class="mt-3 block text-sm font-semibold text-sea-700">{{ __('site.all_from_developer', ['name' => $p->developer->name]) }} <span class="inline-block rtl:-scale-x-100">→</span></a>
                </div>
            @endif

            <div class="flex flex-col gap-2">
                @if ($mapUrl)<a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="btn-ghost">{{ __('site.route') }}</a>@endif
                @if ($p->source_url)<a href="{{ $p->source_url }}" target="_blank" rel="noopener nofollow" class="btn-ghost">{{ __($p->developer?->isAgency() ? 'site.agency_page' : 'site.developer_page') }} ↗</a>@endif
            </div>
        </aside>
    </div>

    @if ($fromDeveloper->isNotEmpty())
        <section class="mt-16">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.more_from_developer', ['name' => $p->developer->name]) }}</h2>
                <a href="{{ $p->developer->url() }}" class="text-sm font-semibold text-sea-700 hover:text-sea-800">{{ __('site.all_from_developer', ['name' => $p->developer->name]) }} <span class="inline-block rtl:-scale-x-100">→</span></a>
            </div>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($fromDeveloper as $s) @include('partials.property-card', ['p' => $s]) @endforeach
            </div>
        </section>
    @endif

    @if ($similar->isNotEmpty())
        <section class="mt-16">
            <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.similar') }}</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($similar as $s) @include('partials.property-card', ['p' => $s]) @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
