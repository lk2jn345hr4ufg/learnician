@extends('layouts.app')
@php
    $p = $project; $title = $p->tr('name'); $images = $p->images ?? [];
    $beds = $p->bedrooms_min !== null ? ($p->bedrooms_max && $p->bedrooms_max != $p->bedrooms_min ? "{$p->bedrooms_min}–{$p->bedrooms_max}" : $p->bedrooms_min) : null;
    $facts = array_filter([
        __('site.type') => $p->type?->tr('name'),
        __('site.city') => $p->city?->tr('name'),
        __('site.address') => $p->address && $p->address !== $p->city?->tr('name') ? $p->address : null,
        __('site.construction') => $p->construction_status ? __('site.status.' . $p->construction_status) : null,
        __('site.completion') => $p->completion_date?->translatedFormat('F Y'),
        __('site.units_total') => $p->units_total,
        __('site.bedrooms') => $beds,
        __('site.plot') => $p->area_plot ? number_format((float) $p->area_plot) . ' ' . __('site.sqm') : null,
        __('site.to_sea') => $p->distance_to_sea ? number_format($p->distance_to_sea) . ' ' . __('site.m') : null,
    ], fn ($v) => $v !== null && $v !== '');
@endphp
@section('title', $title)
@section('canonical', route('project', $p->routeSlug()))
@section('og_image', $images[0] ?? '')
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => [__('site.nav.projects') => route('projects'), $title => null]])
    {!! \App\Support\JsonLd::script([
        '@type' => 'Product', 'name' => $title, 'url' => route('project', $p->routeSlug()), 'image' => array_slice($images, 0, 5),
        'description' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $p->descriptionHtml())), 5000),
        'brand' => $p->developer ? ['@type' => 'Organization', 'name' => $p->developer->name] : null,
        'offers' => $p->price_from ? ['@type' => 'AggregateOffer', 'priceCurrency' => $p->currency ?: 'EUR',
            'lowPrice' => (float) $p->price_from, 'highPrice' => (float) ($p->price_to ?: $p->price_from)] : null,
    ]) !!}
    <div class="grid gap-8 lg:grid-cols-[1fr_360px]">
        <div class="min-w-0">
            @include('partials.gallery', ['images' => $images, 'alt' => $title])
            <div class="mt-6 flex flex-wrap items-center gap-2">
                <span class="chip tag-{{ $p->sale_status }}">{{ __('site.status.' . $p->sale_status) }}</span>
                @if ($p->construction_status)<span class="chip bg-slate-100 text-slate-700">{{ __('site.status.' . $p->construction_status) }}</span>@endif
            </div>
            <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-slate-900">{{ $title }}</h1>
            <div class="mt-1 text-slate-500">{{ collect([$p->city?->tr('name'), $p->address])->filter()->unique()->join(' · ') }}</div>
            @if ($p->price_from)<div class="mt-3 text-2xl font-extrabold text-sea-700">{{ __('site.from') }} {{ money($p->price_from, $p->currency) }}@if ($p->price_to && $p->price_to > $p->price_from) – {{ money($p->price_to, $p->currency) }}@endif</div>@endif

            @if ($facts)
                <dl class="mt-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 sm:grid-cols-3">
                    @foreach ($facts as $label => $value)
                        <div class="bg-white p-4"><dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt><dd class="mt-1 font-bold text-slate-900">{{ $value }}</dd></div>
                    @endforeach
                    @for ($i = 0; $i < (3 - count($facts) % 3) % 3; $i++)<div class="hidden bg-white sm:block"></div>@endfor
                </dl>
            @endif

            @if ($d = $p->descriptionHtml())
                <h2 class="mt-8 text-xl font-bold text-slate-900">{{ __('site.description') }}</h2>
                <div class="prose-lite mt-3 text-slate-700">{!! $d !!}</div>
            @endif
            @if ($p->amenities)
                <h2 class="mt-8 text-xl font-bold text-slate-900">{{ __('site.features') }}</h2>
                <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach ($p->amenities as $a)
                        <li class="flex gap-2 text-sm text-slate-700"><span class="text-sea-600">✓</span>{{ $a }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($p->nearby)
                <h2 class="mt-8 text-xl font-bold text-slate-900">{{ __('site.nearby') }}</h2>
                <dl class="mt-3 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                    @foreach ($p->nearby as $n)
                        <div class="flex justify-between border-b border-dashed border-slate-200 py-1.5 text-sm">
                            <dt class="text-slate-600">{{ $n['name'] ?? '' }}</dt><dd class="font-semibold text-slate-900">{{ $n['distance'] ?? '' }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if ($units->isNotEmpty())
                <h2 class="mt-10 text-xl font-bold text-slate-900">{{ __('site.units') }}</h2>
                <div class="card mt-4 overflow-x-auto">
                    <table class="w-full text-start text-sm">
                        <thead class="text-xs text-slate-500 uppercase"><tr><th class="p-3">{{ __('site.type') }}</th><th class="p-3">{{ __('site.bedrooms') }}</th><th class="p-3">{{ __('site.area') }}</th><th class="p-3">{{ __('site.price_from') }}</th><th class="p-3"></th></tr></thead>
                        <tbody>
                        @foreach ($units as $u)
                            <tr class="border-t border-slate-100 {{ $u->isOffMarket() || $u->sale_status === 'sold' ? 'text-slate-400' : '' }}">
                                <td class="p-3"><a href="{{ route('property', $u->routeSlug()) }}" class="font-semibold hover:text-sea-700">{{ $u->tr('title') }}</a></td>
                                <td class="p-3">{{ $u->bedrooms }}</td>
                                <td class="p-3">{{ $u->area_covered ? num($u->area_covered) . ' ' . __('site.sqm') : '' }}</td>
                                <td class="p-3 font-bold">{{ money($u->price, $u->currency) }}</td>
                                <td class="p-3"><span class="chip tag-{{ $u->sale_status }}">{{ __('site.status.' . $u->sale_status) }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($p->lat && $p->lng)
                <iframe class="mt-8 aspect-[16/9] w-full rounded-2xl border-0" loading="lazy" src="https://maps.google.com/maps?q={{ $p->lat }},{{ $p->lng }}&z=14&output=embed"></iframe>
            @endif
        </div>
        <aside class="space-y-5 lg:sticky lg:top-24 lg:self-start">
            @include('partials.lead-form', ['subject' => $p, 'title' => $title])
            @if ($p->developer)
                <a href="{{ $p->developer->url() }}" class="card block p-5 hover:border-sea-200">
                    <div class="text-xs font-semibold text-slate-500 uppercase">{{ __($p->developer->isAgency() ? 'site.agency' : 'site.developer') }}</div>
                    <div class="mt-1 text-lg font-bold">{{ $p->developer->name }}</div>
                </a>
            @endif
            @if ($p->source_url)<a href="{{ $p->source_url }}" target="_blank" rel="noopener nofollow" class="btn-ghost w-full">{{ __($p->developer?->isAgency() ? 'site.agency_page' : 'site.developer_page') }} ↗</a>@endif
        </aside>
    </div>
</div>
@endsection
