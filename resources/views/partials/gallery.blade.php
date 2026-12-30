{{-- $images (list of URLs), $alt --}}
@if ($images)
<div data-gallery class="overflow-hidden rounded-2xl bg-slate-900 select-none">
    <div class="relative aspect-[16/10] overflow-hidden">
        {{-- blurred copy of the current photo fills the empty sides instead of black bars --}}
        <div data-gallery-bg class="absolute inset-0 scale-110 bg-cover bg-center opacity-60 blur-2xl" style="background-image:url('{{ $images[0] }}')"></div>
        <img data-gallery-main src="{{ $images[0] }}" alt="{{ $alt }}" class="relative z-10 block h-full w-full cursor-zoom-in object-contain">
        @if (count($images) > 1)
            <button type="button" data-gallery-prev aria-label="Previous" class="absolute top-1/2 left-3 z-20 grid size-10 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-slate-900 shadow-md transition hover:bg-white">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <button type="button" data-gallery-next aria-label="Next" class="absolute top-1/2 right-3 z-20 grid size-10 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-slate-900 shadow-md transition hover:bg-white">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg>
            </button>
            <span data-gallery-counter class="absolute right-3 bottom-3 z-20 rounded-full bg-black/60 px-2.5 py-1 text-xs font-semibold text-white">1 / {{ count($images) }}</span>
        @endif
    </div>
    @if (count($images) > 1)
        <div class="grid auto-cols-[96px] grid-flow-col gap-2 overflow-x-auto p-2 [scrollbar-width:thin]">
            @foreach ($images as $i => $img)
                <button type="button" data-gallery-thumb data-full="{{ $img }}" aria-label="{{ $i + 1 }} / {{ count($images) }}"
                    class="relative block h-16 w-24 overflow-hidden rounded-lg bg-slate-800 opacity-60 transition hover:opacity-100 {{ $i === 0 ? 'opacity-100 ring-2 ring-sand-400' : '' }}">
                    <img src="{{ $img }}" alt="{{ $alt }} — {{ $i + 1 }}" loading="lazy" width="96" height="64" class="absolute inset-0 block h-full w-full object-cover">
                </button>
            @endforeach
        </div>
    @endif
</div>
@endif
