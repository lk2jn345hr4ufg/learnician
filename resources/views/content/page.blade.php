@extends('layouts.app')
@section('title', $page->title)
@section('description', $page->meta_description ?? '')
@section('canonical', $canonical)
@section('content')
<article class="container-x max-w-3xl pt-10">
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $page->title }}</h1>
    <div class="prose-lite mt-6 text-slate-700">{!! $page->body !!}</div>
    @if ($page->slug === 'contact-us')
        <div class="mt-8">@include('partials.lead-form', ['subject' => null, 'title' => config('app.brand')])</div>
    @endif
</article>
@endsection
