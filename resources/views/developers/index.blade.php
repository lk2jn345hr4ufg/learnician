@extends('layouts.app')
@php
    $agency = ($kind ?? 'developer') === 'agency';
    $route = $agency ? 'agencies' : 'developers';
    $heading = $currentCity ? __($agency ? 'site.agencies_in' : 'site.developers_in', ['city' => $currentCity->tr('name')]) : __($agency ? 'site.agencies_title' : 'site.developers_title');
@endphp
@section('title', ($currentCity ?? null) ? $heading : $heading . ' ' . \App\Support\Meta::inForm($market))
@section('description', __($agency ? 'site.agencies_meta' : 'site.developers_meta', ['place' => \App\Support\Meta::inForm($currentCity ?? $market), 'site' => config('app.brand')]))
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => [__('site.nav.' . $route) => $currentCity ? route($route) : null] + ($currentCity ? [$currentCity->tr('name') => null] : [])])
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $heading }}</h1>
    @if ($agency)<p class="mt-2 max-w-2xl text-slate-500">{{ __('site.agencies_intro') }}</p>@endif
    <div class="mt-5 flex flex-wrap gap-1.5">
        <a href="{{ route($route) }}" class="chip {{ ! $currentCity ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">{{ __('site.all_cities') }}</a>
        @foreach ($cities as $c)
            <a href="{{ route($route, $c->slugFor()) }}" class="chip {{ $currentCity?->id === $c->id ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:ring-sea-300' }}">{{ $c->tr('name') }}</a>
        @endforeach
    </div>
    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($developers as $d)
            <a href="{{ $d->url() }}" class="card flex items-center gap-4 p-5 transition hover:border-sea-200 hover:shadow-md">
                <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-sand-100 text-xl font-extrabold text-sand-500">
                    @if ($d->logo)<img src="{{ $d->logo }}" alt="{{ $d->name }}" class="size-full object-contain p-1">@else{{ mb_substr($d->name, 0, 1) }}@endif
                </div>
                <div class="min-w-0">
                    <div class="truncate font-bold text-slate-900">{{ $d->name }}</div>
                    <div class="text-sm text-slate-500">
                        @if ($agency && $d->projects_count){{ trans_choice('site.meta.projects', $d->projects_count) }} · @endif{{ trans_choice('site.properties_count', $d->properties_count) }}
                    </div>
                </div>
            </a>
        @empty
            <p class="text-slate-500">{{ __('site.nothing_found') }}</p>
        @endforelse
    </div>
</div>
@endsection
