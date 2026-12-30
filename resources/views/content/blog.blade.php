@extends('layouts.app')
@section('title', __('site.blog_seo_title', ['country' => $market->tr('name')]))
@section('description', __('site.blog_meta', ['country' => $market->tr('name')]))
@section('content')
<div class="container-x pt-8">
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ __('site.blog_title') }}</h1>
    <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($posts as $post)
            <a href="{{ route('post', $post->slug) }}" class="card group overflow-hidden">
                @if ($post->cover)<img src="{{ $post->cover }}" alt="" loading="lazy" class="aspect-[16/9] w-full object-cover">@endif
                <div class="p-5">
                    <div class="text-xs font-semibold text-slate-400">{{ $post->published_at->translatedFormat('j F Y') }}</div>
                    <h2 class="mt-1 text-lg font-bold text-slate-900 group-hover:text-sea-700">{{ $post->title }}</h2>
                    @if ($post->excerpt)<p class="mt-2 line-clamp-3 text-sm text-slate-600">{{ $post->excerpt }}</p>@endif
                </div>
            </a>
        @empty
            <p class="text-slate-500">—</p>
        @endforelse
    </div>
    {{ $posts->links() }}
</div>
@endsection
