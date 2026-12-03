@if ($paginator->hasPages())
<nav class="mt-10 flex flex-wrap items-center justify-center gap-1.5" role="navigation">
    @if (! $paginator->onFirstPage())
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-ghost px-3">‹</a>
    @endif
    @foreach ($elements as $element)
        @if (is_string($element))<span class="px-2 text-slate-400">…</span>@endif
        @if (is_array($element))
            @foreach ($element as $page => $url)
                @if ($page == $paginator->currentPage())
                    <span class="btn bg-slate-900 px-3.5 text-white">{{ $page }}</span>
                @else
                    <a href="{{ $url }}" class="btn-ghost px-3.5">{{ $page }}</a>
                @endif
            @endforeach
        @endif
    @endforeach
    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-ghost px-3">›</a>
    @endif
</nav>
@endif
