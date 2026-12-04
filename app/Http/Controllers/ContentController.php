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

    public function post(string $slug)
    {
        $post = Post::published()->where('locale', app()->getLocale())->where('slug', $slug)->firstOrFail();

        return view('content.post', compact('post'));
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

        return view('content.page', compact('page'));
    }
}
