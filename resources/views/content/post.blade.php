@extends('layouts.app')
@section('title', $post->title)
@section('description', $post->meta_description ?: ($post->excerpt ?? ''))
@section('og_image', $post->cover ?? '')
@section('canonical', $canonical)
@section('content')
<article class="container-x max-w-3xl pt-8">
    @include('partials.breadcrumbs', ['items' => [__('site.blog_title') => route('blog'), $post->title => null]])
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">{{ $post->title }}</h1>
    <div class="mt-2 text-sm text-slate-400">{{ $post->published_at->translatedFormat('j F Y') }}</div>
    @if ($post->cover)<img src="{{ $post->cover }}" alt="" class="mt-6 w-full rounded-2xl">@endif
    <div class="prose-lite mt-6 text-slate-700">{!! $post->body !!}</div>
</article>
@endsection
