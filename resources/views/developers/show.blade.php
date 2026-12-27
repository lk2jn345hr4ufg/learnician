@extends('layouts.app')
@section('title', $developer->name)
@section('canonical', $developer->url() . ($properties->currentPage() > 1 ? '?page=' . $properties->currentPage() : ''))
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => [__($developer->isAgency() ? 'site.nav.agencies' : 'site.nav.developers') => route($developer->isAgency() ? 'agencies' : 'developers'), $developer->name => null]])
    <div class="card flex flex-col gap-6 p-6 sm:flex-row sm:items-center">
        <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-2xl bg-sand-100 text-3xl font-extrabold text-sand-500">
            @if ($developer->logo)<img src="{{ $developer->logo }}" alt="{{ $developer->name }}" class="size-full object-contain p-2">@else{{ mb_substr($developer->name, 0, 1) }}@endif
        </div>
        <div class="flex-1">
            @if ($developer->isAgency())<div class="text-xs font-bold tracking-wide text-sea-700 uppercase">{{ __('site.agency') }}</div>@endif
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $developer->name }}</h1>
            <div class="mt-2 flex flex-wrap gap-4 text-sm font-semibold">
                @if ($developer->website)<a href="{{ $developer->website }}" target="_blank" rel="noopener nofollow" class="text-sea-700">{{ __('site.website') }} ↗</a>@endif
                @if ($developer->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $developer->phone) }}" class="text-slate-700">{{ $developer->phone }}</a>@endif
            </div>
            @if ($d = $developer->tr('description'))<div class="prose-lite mt-3 text-sm text-slate-600">{!! $d !!}</div>@endif
        </div>
    </div>

    @if ($projects->isNotEmpty())
        <div class="mt-12 flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.nav.projects') }} <span class="text-slate-400">{{ $projectsTotal }}</span></h2>
            @if ($projectsTotal > $projects->count())
                <a href="{{ route('projects', ['developer' => $developer->id]) }}" class="text-sm font-bold text-sea-700 hover:text-sea-900">{{ __('site.view_all') }} ({{ $projectsTotal }}) →</a>
            @endif
        </div>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($projects as $p) @include('partials.project-card', ['p' => $p]) @endforeach
        </div>
    @endif

    <h2 class="mt-12 text-2xl font-extrabold tracking-tight text-slate-900">{{ __('site.nav.properties') }} <span class="text-slate-400">{{ $properties->total() }}</span></h2>
    <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        @forelse ($properties as $p) @include('partials.property-card', ['p' => $p]) @empty <p class="text-slate-500">{{ __('site.nothing_found') }}</p> @endforelse
    </div>
    {{ $properties->links() }}
</div>
@endsection
