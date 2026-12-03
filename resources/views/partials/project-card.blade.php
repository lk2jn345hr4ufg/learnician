<a href="{{ route('project', $p->routeSlug()) }}" class="group card flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-lg hover:shadow-slate-200/70">
    <div class="relative aspect-[16/10] overflow-hidden bg-slate-100">
        @if ($img = $p->mainImage())<img src="{{ $img }}" alt="{{ $p->tr('name') }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">@endif
        @if ($p->sale_status !== 'on_sale')<span class="chip tag-{{ $p->sale_status }} absolute top-3 right-3">{{ __('site.status.' . $p->sale_status) }}</span>@endif
    </div>
    <div class="p-4">
        <h3 class="font-bold text-slate-900 group-hover:text-sea-700">{{ $p->tr('name') }}</h3>
        <div class="mt-1 text-sm text-slate-500">{{ collect([$p->city?->tr('name'), $p->developer?->name])->filter()->join(' · ') }}</div>
        @if ($p->price_from)<div class="mt-2 text-sm font-bold text-slate-900">{{ __('site.from') }} {{ money($p->price_from, $p->currency) }}</div>@endif
    </div>
</a>
