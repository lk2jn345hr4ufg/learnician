@extends('layouts.app')
@section('title', __('site.projects_title'))
@section('content')
<div class="container-x pt-8">
    @include('partials.breadcrumbs', ['items' => [__('site.nav.projects') => null]])
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('site.projects_title') }}</h1>
        <form method="get" data-autosubmit class="flex gap-2">
            <select name="city" class="input w-auto"><option value="">{{ __('site.all_cities') }}</option>@foreach ($cityOptions as $c)<option value="{{ $c->id }}" @selected(request('city') == $c->id)>{{ $c->tr('name') }}</option>@endforeach</select>
            <select name="type" class="input w-auto"><option value="">{{ __('site.all_types') }}</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(request('type') == $t->id)>{{ $t->tr('name') }}</option>@endforeach</select>
        </form>
    </div>
    <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        @forelse ($projects as $p) @include('partials.project-card', ['p' => $p]) @empty <p class="text-slate-500">{{ __('site.nothing_found') }}</p> @endforelse
    </div>
    {{ $projects->links() }}
</div>
@endsection
