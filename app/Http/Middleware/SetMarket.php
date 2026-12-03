<?php

namespace App\Http\Middleware;

use App\Models\Country;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Resolves /{country}/{locale}/… into the current market + language. */
class SetMarket
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $country = Country::where('code', $route->parameter('country', 'cyprus'))->where('is_active', true)->first();
        abort_unless($country, 404);

        $locale = $route->parameter('locale', $country->default_locale);
        if (! $country->supports($locale)) {
            // e.g. /kz/en → /kz/ru
            $path = preg_replace('#^' . preg_quote($country->code, '#') . '/' . preg_quote($locale, '#') . '#', $country->code . '/' . $country->default_locale, $request->path());

            return redirect('/' . $path, 301);
        }

        app()->setLocale($locale);
        URL::defaults(['country' => $country->code, 'locale' => $locale]);
        View::share('market', $country);
        $request->attributes->set('market', $country);
        $route->forgetParameter('country');
        $route->forgetParameter('locale');

        return $next($request);
    }
}
