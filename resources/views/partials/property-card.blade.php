@php /** @var \App\Models\Property $p */ @endphp
<article class="group card relative flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lg hover:shadow-slate-200/70">
    <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
        @if ($img = $p->mainImage())
            <img src="{{ $img }}" alt="{{ $p->tr('title') }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
        @else
            <div class="grid size-full place-items-center text-slate-300"><svg class="size-12" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M3 10.5 12 4l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></div>
        @endif
        @if ($p->type)<span class="chip absolute top-3 left-3 bg-white/95 text-slate-700 shadow-sm">{{ $p->type->tr('name') }}</span>@endif
        @if ($p->sale_status !== 'available')<span class="chip tag-{{ $p->sale_status }} absolute top-3 right-3 shadow-sm">{{ __('site.status.' . $p->sale_status) }}</span>@endif
    </div>
    <div class="flex flex-1 flex-col p-4">
        <div class="text-lg font-extrabold text-slate-900">{{ money($p->price, $p->currency) }}</div>
        <h3 class="mt-1 line-clamp-2 text-sm font-semibold text-slate-700 group-hover:text-sea-700"><a href="{{ route('property', $p->routeSlug()) }}" class="after:absolute after:inset-0">{{ $p->tr('title') }}</a></h3>
        <div class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 pt-3 text-xs font-medium text-slate-500">
            @if ($p->city)<a href="{{ route('city', $p->city->slugFor()) }}" class="relative z-10 flex items-center gap-1 hover:text-sea-700 hover:underline"><svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>{{ $p->city->tr('name') }}</a>@endif
            @if ($p->bedrooms !== null)<span>{{ $p->bedrooms }} {{ __('site.bedrooms_short') }}</span>@endif
            @if ($p->area_covered)<span>{{ num($p->area_covered) }} {{ __('site.sqm') }}</span>@endif
        </div>
        @if ($p->developer)<a href="{{ route('developer', $p->developer->slug) }}" class="relative z-10 mt-2 self-start truncate text-xs text-slate-400 hover:text-sea-700 hover:underline">{{ $p->developer->name }}</a>@endif
    </div>
</article>
