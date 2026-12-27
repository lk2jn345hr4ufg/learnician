<?php

use App\Models\Country;

if (! function_exists('money')) {
    function money($amount, string $currency = 'EUR'): string
    {
        if ($amount === null || (float) $amount <= 0) {
            return __('site.price_on_request');
        }
        $symbol = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'KZT' => '₸'][$currency] ?? $currency . ' ';

        return $symbol . number_format((float) $amount, 0, '.', ',');
    }
}

if (! function_exists('num')) {
    function num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    }
}

if (! function_exists('localized_url')) {
    /** Current URL in another locale of the same market (keeps the path, swaps the locale segment). */
    function localized_url(Country $market, string $locale): string
    {
        $route = request()->route();
        $name = $route?->getName();
        // market routes ({country}/{locale}/…; SetMarket drops those two parameters): rebuild the route with
        // the other locale's own slugs — /uk/…/kvartyry/limassol-ukr, not /uk/…/apartments/limassol
        if ($name && str_starts_with($route->uri(), '{country}/{locale}')) {
            $params = array_filter($route->parameters(), fn ($v) => is_scalar($v));
            $params['country'] = $market->code;
            $params['locale'] = $locale;
            foreach (['type' => \App\Models\PropertyType::class, 'city' => \App\Models\City::class] as $key => $class) {
                if (! empty($params[$key])) {
                    $model = $class::query()->whereSlug((string) $params[$key], app()->getLocale())
                        ->when($key === 'city', fn ($q) => $q->where('country_id', $market->id))->first();
                    $model && $params[$key] = $model->slugFor($locale);
                }
            }

            return route($name, $params);
        }

        $path = request()->path();
        $prefix = $market->code . '/' . app()->getLocale();
        $new = str_starts_with($path, $prefix) ? $market->code . '/' . $locale . substr($path, strlen($prefix)) : $market->code . '/' . $locale;

        return url($new);
    }
}
