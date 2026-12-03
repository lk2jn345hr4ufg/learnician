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
        $path = request()->path();
        $prefix = $market->code . '/' . app()->getLocale();
        $new = str_starts_with($path, $prefix) ? $market->code . '/' . $locale . substr($path, strlen($prefix)) : $market->code . '/' . $locale;

        return url($new);
    }
}
