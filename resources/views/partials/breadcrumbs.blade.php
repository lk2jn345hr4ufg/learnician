<nav aria-label="Breadcrumb" class="mb-4 flex flex-wrap items-center gap-1.5 text-xs font-medium text-slate-500">
    <a href="{{ route('home') }}" class="hover:text-slate-800">{{ __('site.home') }}</a>
    @foreach ($items as $label => $url)
        <span class="text-slate-300">/</span>
        @if ($url)<a href="{{ $url }}" class="hover:text-slate-800">{{ $label }}</a>@else<span class="text-slate-700">{{ $label }}</span>@endif
    @endforeach
</nav>
{!! \App\Support\JsonLd::breadcrumbs([__('site.home') => route('home')] + $items) !!}
