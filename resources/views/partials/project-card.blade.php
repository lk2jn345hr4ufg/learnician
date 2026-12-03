@php /** @var \App\Models\Project $p */ @endphp
{{-- Whole card is clickable via the stretched title link; city/developer links sit above it (z-10). --}}
<article class="group card relative flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lg hover:shadow-slate-200/70">
    <div class="relative aspect-[16/10] overflow-hidden bg-slate-100">
        @if ($img = $p->mainImage())<img src="{{ $img }}" alt="{{ $p->tr('name') }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">@endif
        @if ($p->sale_status !== 'on_sale')<span class="chip tag-{{ $p->sale_status }} absolute top-3 right-3">{{ __('site.status.' . $p->sale_status) }}</span>@endif
    </div>
    <div class="p-4">
        <h3 class="font-bold text-slate-900 group-hover:text-sea-700">
            <a href="{{ route('project', $p->routeSlug()) }}" class="after:absolute after:inset-0">{{ $p->tr('name') }}</a>
        </h3>
        @if ($p->city || $p->developer)
            <div class="mt-1 flex flex-wrap items-center gap-x-1.5 text-sm text-slate-500">
                @if ($p->city)<a href="{{ route('city', $p->city->slugFor()) }}" class="relative z-10 hover:text-sea-700 hover:underline">{{ $p->city->tr('name') }}</a>@endif
                @if ($p->city && $p->developer)<span aria-hidden="true">·</span>@endif
                @if ($p->developer)<a href="{{ route('developer', $p->developer->slug) }}" class="relative z-10 hover:text-sea-700 hover:underline">{{ $p->developer->name }}</a>@endif
            </div>
        @endif
        @if ($p->price_from)<div class="mt-2 text-sm font-bold text-slate-900">{{ __('site.from') }} {{ money($p->price_from, $p->currency) }}</div>@endif
    </div>
</article>
