<?php

namespace App\Http\Controllers;

use App\Models\Business;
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

    public function businesses(Request $request, ?string $category = null)
    {
        $market = $request->attributes->get('market');
        $q = Business::where('country_id', $market->id)->where('is_published', true);
        $categoryName = null;
        if ($category !== null) {
            $categoryName = (clone $q)->where('category_slug', $category)->value('category');
            if ($categoryName === null) {
                // Category with no businesses (yet) → the directory hub, so old links never 404.
                return redirect()->to(url($request->segment(1) . '/' . $request->segment(2) . '/' . $request->segment(3)), 301);
            }
            $q->where('category_slug', $category);
        }
        $businesses = $q->with('city')->orderBy('name')->paginate(30)->withQueryString();
        $categories = Business::where('country_id', $market->id)->where('is_published', true)->whereNotNull('category_slug')
            ->selectRaw('category_slug, MIN(category) as category, COUNT(*) as n')->groupBy('category_slug')->orderBy('category')->get();

        return view('content.businesses', compact('businesses', 'categories', 'categoryName'));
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
