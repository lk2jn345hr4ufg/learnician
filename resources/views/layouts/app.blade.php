@php
    $loc = app()->getLocale();
    $nav = [
        ['properties', __('site.nav.properties'), route('properties')],
        ['projects', __('site.nav.projects'), route('projects')],
        ['developers', __('site.nav.developers'), route('developers')],
        ...(\App\Models\Developer::where('country_id', $market->id)->where('is_active', true)->agencies()->exists()
            ? [['agencies', __('site.nav.agencies'), route('agencies')]] : []),
        ['blog', __('site.nav.blog'), route('blog')],
        ['about', __('site.nav.about'), route('page', [$loc, 'about-us'])],
        ['contact', __('site.nav.contact'), route('page', [$loc, 'contact-us'])],
    ];
    $countries = \App\Models\Country::where('is_active', true)->orderBy('sort')->get();
@endphp
<!DOCTYPE html>
<html lang="{{ $loc }}" dir="{{ in_array($loc, config('app.rtl_locales', [])) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
@php
    // $meta comes from App\Support\Meta (generated); other pages use the title/description sections.
    $sectionTitle = html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES | ENT_HTML5);
    $pageTitle = isset($meta) ? $meta['title'] : ($sectionTitle !== '' ? $sectionTitle . ' — ' . config('app.brand') : config('app.brand') . ' — ' . __('site.tagline', ['country' => $market->tr('name')]));
    $pageDescription = isset($meta) ? $meta['description'] : (html_entity_decode(trim($__env->yieldContent('description')), ENT_QUOTES | ENT_HTML5) ?: __('site.hero_text'));
    $canonicalUrl = html_entity_decode(trim($__env->yieldContent('canonical')), ENT_QUOTES | ENT_HTML5);
    // No canonical of its own: the address without query filters (keeps ?page=N past page 1).
    if ($canonicalUrl === '') {
        $pageNo = (int) request()->query('page');
        $canonicalUrl = url()->current() . ($pageNo > 1 ? '?page=' . $pageNo : '');
    }
    // A market with no listings yet (e.g. Kazakhstan): its catalogue pages stay out of Google until it has some.
    $emptyMarket = request()->routeIs('home', 'properties', 'properties.type', 'properties.type.city', 'city', 'projects', 'developers', 'agencies')
        && ! \Illuminate\Support\Facades\Cache::remember("market.{$market->id}.has_listings", 600,
            fn () => \App\Models\Property::available()->where('country_id', $market->id)->exists());
    $ogImage = trim($__env->yieldContent('og_image')) ?: asset('images/og-default.png');
@endphp
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    @hasSection('robots')
        @yield('robots')
    @elseif ($emptyMarket)
        <meta name="robots" content="noindex,follow">
    @endif
    @if (isset($alternates))
        {{-- pages with their own list of translations (blog posts): hreflang only when a translation exists --}}
        @if (count($alternates) > 1)
            @foreach ($alternates as $l => $href)
                <link rel="alternate" hreflang="{{ $l }}" href="{{ $href }}">
            @endforeach
            <link rel="alternate" hreflang="x-default" href="{{ $alternates[$market->default_locale] ?? $alternates['en'] ?? reset($alternates) }}">
        @endif
    @elseif (request()->route()?->getName() && ! request()->routeIs('page'))
        @foreach ($market->locales as $l)
            <link rel="alternate" hreflang="{{ $l }}" href="{{ localized_url($market, $l) }}">
        @endforeach
        <link rel="alternate" hreflang="x-default" href="{{ localized_url($market, $market->default_locale) }}">
    @endif
    <meta property="og:site_name" content="{{ config('app.brand') }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl ?: url()->current() }}">
    <meta property="og:locale" content="{{ ['en' => 'en_US', 'uk' => 'uk_UA', 'ru' => 'ru_RU', 'he' => 'he_IL'][$loc] ?? $loc }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    @if (request()->routeIs('home'))
        {!! \App\Support\JsonLd::script(['@graph' => [
            ['@type' => 'Organization', '@id' => url('/') . '#org', 'name' => config('app.brand'), 'url' => url('/'), 'logo' => asset('icon-512.png')],
            ['@type' => 'WebSite', 'name' => config('app.brand'), 'url' => route('home'), 'inLanguage' => $loc, 'publisher' => ['@id' => url('/') . '#org']],
        ]]) !!}
    @endif
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#0F7A88">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($gtm = config('services.gtm'))
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $gtm }}');</script>
        <script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date());</script>
    @endif
    @stack('head')
</head>
<body class="min-h-screen bg-sand-50 font-sans text-slate-800 antialiased">
@if ($gtm = config('services.gtm'))
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $gtm }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
<header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/90 backdrop-blur">
    <div class="container-x flex h-16 items-center gap-6">
        <a href="{{ route('home') }}" class="flex items-center gap-2 text-lg font-extrabold tracking-tight text-sea-900">
            @include('partials.logo-mark') <span>spiti<span class="font-semibold text-sea-600">.estate</span></span>
        </a>
        <nav class="hidden flex-1 items-center gap-1 lg:flex">
            @foreach ($nav as [$key, $label, $url])
                <a href="{{ $url }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ str_starts_with(url()->current(), $url) && $key !== 'about' ? 'text-sea-700' : 'text-slate-600 hover:text-slate-900' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="ms-auto flex items-center gap-2">
            @if ($countries->count() > 1)
                <div class="hidden items-center rounded-lg border border-slate-200 p-0.5 text-xs font-bold sm:flex">
                    @foreach ($countries as $c)
                        <a href="{{ url($c->code . '/' . ($c->supports($loc) ? $loc : $c->default_locale)) }}" class="rounded-md px-2 py-1 {{ $c->id === $market->id ? 'bg-sea-600 text-white' : 'text-slate-500 hover:text-slate-800' }}">{{ $c->code === 'cyprus' ? 'CY' : strtoupper($c->code) }}</a>
                    @endforeach
                </div>
            @endif
            @if (count($market->locales) > 1)
                <div class="flex items-center rounded-lg border border-slate-200 p-0.5 text-xs font-bold">
                    @foreach ($market->locales as $l)
                        <a href="{{ isset($alternates) ? ($alternates[$l] ?? route('home', ['locale' => $l])) : localized_url($market, $l) }}" class="rounded-md px-2 py-1 uppercase {{ $l === $loc ? 'bg-slate-900 text-white' : 'text-slate-500 hover:text-slate-800' }}">{{ $l === 'uk' ? 'UA' : $l }}</a>
                    @endforeach
                </div>
            @endif
            <button type="button" class="btn-ghost px-2.5 lg:hidden" data-toggle="mobile-nav" aria-label="Menu">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
    </div>
    <nav id="mobile-nav" class="hidden border-t border-slate-100 bg-white lg:hidden">
        <div class="container-x grid gap-1 py-3">
            @foreach ($nav as [$key, $label, $url])
                <a href="{{ $url }}" class="rounded-lg px-3 py-2 font-semibold text-slate-700 hover:bg-slate-50">{{ $label }}</a>
            @endforeach
        </div>
    </nav>
</header>

<main>@yield('content')</main>

<footer class="mt-20 bg-sea-900 text-sea-100">
    <div class="container-x grid gap-10 py-12 md:grid-cols-4">
        <div class="md:col-span-2">
            <div class="flex items-center gap-2 text-lg font-extrabold text-white">@include('partials.logo-mark', ['bg' => '#FFFFFF', 'fg' => '#0F7A88']) <span>spiti<span class="font-semibold text-sand-400">.estate</span></span></div>
            <p class="mt-3 max-w-md text-sm text-sea-200">{{ __('site.footer_text') }}</p>
            @if ($market->phone)<p class="mt-3 text-sm font-semibold text-white">{{ $market->phone }}</p>@endif
        </div>
        <div>
            <div class="mb-3 text-xs font-bold tracking-wider text-sea-200 uppercase">{{ __('site.nav.properties') }}</div>
            <ul class="space-y-2 text-sm">
                @foreach (\App\Models\PropertyType::orderBy('sort')->get() as $t)
                    <li><a class="hover:text-white" href="{{ route('properties.type', $t->slugFor()) }}">{{ $t->tr('name') }}</a></li>
                @endforeach
            </ul>
        </div>
        <div>
            <div class="mb-3 text-xs font-bold tracking-wider text-sea-200 uppercase">{{ __('site.popular_cities') }}</div>
            <ul class="space-y-2 text-sm">
                @foreach ($market->cities()->where('is_active', true)->limit(8)->get() as $c)
                    <li><a class="hover:text-white" href="{{ route('city', $c->slugFor()) }}">{{ $c->tr('name') }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10">
        <div class="container-x flex flex-wrap items-center justify-between gap-2 py-5 text-xs text-sea-200">
            <span>© {{ date('Y') }} {{ config('app.brand') }}. {{ __('site.rights') }}</span>
            <span class="flex gap-4">
                <a href="{{ route('page', [$loc, 'about-us']) }}" class="hover:text-white">{{ __('site.nav.about') }}</a>
                <a href="{{ route('page', [$loc, 'contact-us']) }}" class="hover:text-white">{{ __('site.nav.contact') }}</a>
            </span>
        </div>
    </div>
</footer>
@stack('scripts')
</body>
</html>
