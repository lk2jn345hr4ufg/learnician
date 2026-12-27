<?php

namespace App\Support;

/**
 * schema.org JSON-LD built in PHP. Blade must never see the literal "@context" (since Laravel 12 it is the
 * Context directive and gets compiled to PHP), so templates only echo JsonLd::script(...).
 */
class JsonLd
{
    public static function script(array $data): string
    {
        $data = ['@context' => 'https://schema.org'] + self::clean($data);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        return '<script type="application/ld+json">' . $json . '</script>';
    }

    /** @param array<string,?string> $items label => url (the current page last, url may be null) */
    public static function breadcrumbs(array $items): string
    {
        $list = [];
        $i = 0;
        foreach ($items as $label => $url) {
            $list[] = array_filter(['@type' => 'ListItem', 'position' => ++$i, 'name' => (string) $label, 'item' => $url ?: url()->current()]);
        }

        return self::script(['@type' => 'BreadcrumbList', 'itemListElement' => $list]);
    }

    private static function clean(array $a): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $v = self::clean($v);
            }
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            $out[$k] = $v;
        }

        return $out;
    }
}
