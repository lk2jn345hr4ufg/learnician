<?php

namespace Database\Seeders;

use App\Models\Redirect;
use Illuminate\Database\Seeder;

/**
 * 301s for old learnician.com URLs that have no 1:1 page on the new site.
 * Everything else from the old URL map keeps its exact URL (same slugs), so it needs no redirect.
 * Safe to re-run: rules are matched by "from" and updated.
 */
class RedirectSeeder extends Seeder
{
    public const RULES = [
        // [from, to, match type, note]
        ['/cyprus/ru/properties/nedvizymost-u-moria', '/cyprus/ru/properties', 'exact', 'Old "property by the sea" category — no such type on the new site'],
        ['/cyprus/ru/properties/nedvizymost-u-moria/*', '/cyprus/ru/city/$1', 'prefix', '…/nedvizymost-u-moria/paphos → city page'],
        ['/kz/ru/properties/apartamenty', '/kz/ru/properties/kvartiry', 'exact', 'KZ duplicate type: apartamenty = kvartiry'],
        ['/kz/ru/properties/apartamenty/*', '/kz/ru/properties/kvartiry/$1', 'prefix', 'KZ duplicate type with city'],
        ['/kz/ru/developers/kazakhstan', '/kz/ru/developers', 'exact', 'Developers hub: "kazakhstan" was a pseudo-city'],
    ];

    /** Rules from earlier versions that must go (business directory is now closed → handled by the route). */
    public const REMOVED = [
        '/cyprus/en/offline-business/tattooo-artists', '/cyprus/en/offline-business/yoga-studios',
        '/cyprus/ru/business/barbershopy', '/kz/ru/business/himchistki',
    ];

    public function run(): void
    {
        Redirect::whereIn('from_path', self::REMOVED)->where('note', 'like', 'Old site URL map:%')->get()->each->delete();

        foreach (self::RULES as [$from, $to, $type, $note]) {
            $existing = Redirect::where('match_type', $type)->get()
                ->first(fn (Redirect $r) => strcasecmp(rtrim($r->from_path, '/'), rtrim($type === 'exact' ? Redirect::normalize($from) : $from, '/')) === 0);
            ($existing ?? new Redirect)->fill([
                'from_path' => $from, 'to_url' => $to, 'match_type' => $type, 'status' => 301,
                'is_active' => true, 'note' => 'Old site URL map: ' . $note,
            ])->save();
        }
    }
}
