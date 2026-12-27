<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

class ContentController extends Controller
{
    public function blog(Request $request)
    {
        $posts = Post::published()->where('locale', app()->getLocale())
            ->where(fn ($q) => $q->whereNull('country_id')->orWhere('country_id', $request->attributes->get('market')->id))
            ->latest('published_at')->paginate(12);

        return view('content.blog', compact('posts'));
    }

    public function post(Request $request, string $slug)
    {
        $market = $request->attributes->get('market');
        $locale = app()->getLocale();
        $post = Post::published()->where('locale', $locale)->where('slug', $slug)->first();

        // An article written for another market lives at that market's address.
        if ($post && $post->country_id && $post->country_id !== $market->id && ($home = Country::find($post->country_id)) && $home->is_active) {
            return redirect()->to($post->url($home->code), 301);
        }

        if (! $post) {
            // The article exists in another language only (e.g. the language switcher on an untranslated post):
            // its translation in this language if there is one, otherwise this language's home page — 301 either way.
            $other = Post::published()->where('slug', $slug)->first();
            abort_unless($other, 404);
            $translation = $other->translations()->get($locale);

            return redirect()->to($translation ? $translation->url($market->code) : route('home'), 301);
        }

        // Articles shown in every market (no country) are one page: canonical = the first market that speaks the language.
        $home = $post->country_id ? $market : (Country::where('is_active', true)->orderBy('sort')->get()->first(fn ($c) => $c->supports($locale)) ?? $market);
        $canonical = $post->url($home->code);

        // hreflang / language switcher: only the languages this article really exists in
        $alternates = $post->translations()->filter(fn ($t) => $home->supports($t->locale))
            ->map(fn ($t) => $t->url($home->code))->put($locale, $canonical)->all();

        return view('content.post', compact('post', 'alternates', 'canonical'));
    }

    /** The business directory was removed: any /business… or /offline-business… URL → market home (301). */
    public function businessesGone()
    {
        return redirect()->route('home', [], 301);
    }

    /** /{locale}/articles/{slug} — outside a market, so pick the first market that speaks this locale. */
    public function page(string $locale, string $slug)
    {
        $market = Country::where('is_active', true)->orderBy('sort')->get()->first(fn ($c) => $c->supports($locale))
            ?? Country::orderBy('sort')->firstOrFail();
        app()->setLocale($locale);
        URL::defaults(['country' => $market->code, 'locale' => $market->supports($locale) ? $locale : $market->default_locale]);
        View::share('market', $market);

        return $this->renderPage($locale, $slug);
    }

    public function marketPage(string $slug)
    {
        return $this->renderPage(app()->getLocale(), $slug);
    }

    private function renderPage(string $locale, string $slug)
    {
        $page = Page::where('slug', $slug)->where('is_published', true)
            ->orderByRaw('locale = ? desc', [$locale])->firstOrFail();

        // One address per page and language (/{locale}/articles/{slug}); hreflang for the languages it exists in.
        $canonical = route('page', [$locale, $slug]);
        $alternates = Page::where('slug', $slug)->where('is_published', true)->pluck('locale')->unique()
            ->mapWithKeys(fn ($l) => [$l => route('page', [$l, $slug])])->all();

        return view('content.page', compact('page', 'canonical', 'alternates'));
    }
}
