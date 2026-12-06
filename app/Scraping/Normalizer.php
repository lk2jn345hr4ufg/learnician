<?php

namespace App\Scraping;

use Carbon\Carbon;

class Normalizer
{
    /** "€ 1.250.000", "1,250,000.50", "350 000 EUR", "121 m²" → float */
    public static function number(?string $s): ?float
    {
        if ($s === null) {
            return null;
        }
        $s = str_replace(["\u{a0}", "\u{202f}", ' ', "'"], '', $s);
        $s = preg_replace('/m²|m2|sq\.?m|кв\.?м/iu', '', $s);
        if (! preg_match('/-?\d[\d.,]*/', $s, $m)) {
            // "five-bedroom", "seven villas"
            $words = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
                'twelve' => 12, 'fifteen' => 15, 'twenty' => 20, 'один' => 1, 'два' => 2, 'три' => 3, 'четыре' => 4, 'пять' => 5, 'чотири' => 4, "п'ять" => 5];
            foreach ($words as $w => $n) {
                if (preg_match('/(^|[^\pL])' . preg_quote($w, '/') . '([^\pL]|$)/iu', $s)) {
                    return (float) $n;
                }
            }

            return null;
        }
        $n = rtrim($m[0], '.,');
        $dots = substr_count($n, '.');
        $commas = substr_count($n, ',');
        if ($dots && $commas) {
            // the last separator is the decimal one
            $dec = strrpos($n, '.') > strrpos($n, ',') ? '.' : ',';
            $thou = $dec === '.' ? ',' : '.';
            $n = str_replace([$thou, $dec], ['', '.'], $n);
        } elseif ($dots + $commas > 1) {
            $n = str_replace(['.', ','], '', $n);           // 1.250.000
        } elseif ($dots + $commas === 1) {
            $sep = $dots ? '.' : ',';
            [$a, $b] = explode($sep, $n);
            $n = strlen($b) === 3 && $a !== '0' && $a !== '-0' ? $a . $b : $a . '.' . $b;
        }

        return is_numeric($n) ? (float) $n : null;
    }

    /** Price with k/m suffixes: "€215k" → 215000, "€1.2m" → 1200000, "Price on call" → null. */
    public static function price(?string $s): ?float
    {
        if ($s === null || ! preg_match('/\d/', $s)) {
            return null;
        }
        $s = str_replace("\u{a0}", ' ', $s);
        if (preg_match('/(\d[\d.,]*)\s*(k|m|mil|mln|million|млн|тыс)\b/iu', $s, $m)) {
            $n = self::number($m[1]);
            $mult = in_array(mb_strtolower($m[2]), ['k', 'тыс'], true) ? 1_000 : 1_000_000;
            // "€1,200mil" = 1.2 million written with a decimal comma (nobody sells a flat for 1.2 billion)
            if ($n !== null && $mult === 1_000_000 && $n >= 1000 && preg_match('/^\d{1,3}[.,]\d{3}$/', $m[1])) {
                $n /= 1000;
            }

            return $n === null ? null : $n * $mult;
        }
        $n = self::number($s);

        return $n !== null && $n >= 1000 ? $n : null;     // "3" next to "Price" is not a price
    }

    /** Finds the most likely asking price in free text: "€350,000", "Price: 350 000 €", "from EUR 1.2m". */
    public static function priceFromText(string $text): ?float
    {
        $text = str_replace("\u{a0}", ' ', $text);
        $patterns = [
            '/(?:€|EUR)\s?(\d[\d.,\s]{3,}\d)(?!\s?(?:m²|m2|sq))/u',
            '/(\d[\d.,\s]{3,}\d)\s?(?:€|EUR)/u',
            '/(?:€|EUR)\s?(\d+(?:[.,]\d+)?)\s?(m|mln|million|млн)\b/iu',
        ];
        $candidates = [];
        foreach ($patterns as $i => $p) {
            if (preg_match_all($p, $text, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $n = self::number(str_replace(' ', '', $m[1]));
                    if ($i === 2 && $n !== null) {
                        $n *= 1_000_000;
                    }
                    if ($n !== null && $n >= 20_000 && $n <= 100_000_000) {
                        $candidates[] = $n;
                    }
                }
            }
        }

        return $candidates[0] ?? null;
    }

    public static function html(string $html): ?string
    {
        $html = preg_replace('#<(script|style|iframe|form|noscript)\b.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<p><br><ul><ol><li><strong><b><em><i><h2><h3><h4>');
        $html = preg_replace('/\s(?:style|class|id|on\w+)="[^"]*"/i', '', $html);
        $html = trim(preg_replace('/\s+/u', ' ', $html));

        return $html === '' ? null : $html;
    }

    /** "Q4 2027", "December 2026", "2027", "12/2026" → Y-m-d (end of period) */
    public static function date(string $s): ?string
    {
        $s = trim($s);
        if (preg_match('/Q([1-4])\D*(20\d\d)/i', $s, $m)) {
            return Carbon::create((int) $m[2], (int) $m[1] * 3, 1)->endOfMonth()->toDateString();
        }
        if (preg_match('/^(\d{1,2})[\/.](20\d\d)$/', $s, $m)) {
            return Carbon::create((int) $m[2], (int) $m[1], 1)->endOfMonth()->toDateString();
        }
        if (preg_match('/^\D*(20\d\d)\D*$/', $s, $m)) {
            return Carbon::create((int) $m[1], 12, 31)->toDateString();
        }
        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return preg_match('/(20\d\d)/', $s, $m) ? Carbon::create((int) $m[1], 12, 31)->toDateString() : null;
        }
    }
}
