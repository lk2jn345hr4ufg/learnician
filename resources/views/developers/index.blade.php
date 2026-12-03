@extends('layouts.app')
@section('title', $currentCity ? __('site.developers_in', ['city' => $currentCity->tr('name')]) : __('site.developers_title'))
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => [__('site.nav.developers') => $currentCity ? route('developers') : null] + ($currentCity ? [$currentCity->tr('name') => null] : [])])
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $currentCity ? __('site.developers_in', ['city' => $currentCity->tr('name')]) : __('site.developers_title') }}</h1>
    <div class="mt-5 flex flex-wrap gap-1.5">
        <a href="{{ route('developers') }}" class="chip {{ ! $currentCity ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">{{ __('site.all_cities') }}</a>
        @foreach ($cities as $c)
            <a href="{{ route('developers', $c->slugFor()) }}" class="chip {{ $currentCity?->id === $c->id ? 'bg-sea-600 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:ring-sea-300' }}">{{ $c->tr('name') }}</a>
        @endforeach
    </div>
    <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($developers as $d)
            <a href="{{ route('developer', $d->slug) }}" class="card flex items-center gap-4 p-5 transition hover:border-sea-200 hover:shadow-md">
                <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-sand-100 text-xl font-extrabold text-sand-500">
                    @if ($d->logo)<img src="{{ $d->logo }}" alt="{{ $d->name }}" class="size-full object-contain p-1">@else{{ mb_substr($d->name, 0, 1) }}@endif
                </div>
                <div class="min-w-0">
                    <div class="truncate font-bold text-slate-900">{{ $d->name }}</div>
                    <div class="text-sm text-slate-500">{{ trans_choice('site.properties_count', $d->properties_count) }}</div>
                </div>
            </a>
        @empty
            <p class="text-slate-500">{{ __('site.nothing_found') }}</p>
        @endforelse
    </div>
</div>
@endsection
