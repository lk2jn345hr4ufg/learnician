<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Post;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke()
    {
        $xml = Cache::remember('sitemap.xml', 3600, function () {
            $urls = [];
            foreach (Country::where('is_active', true)->get() as $c) {
                foreach ($c->locales as $l) {
                    $base = url("{$c->code}/{$l}");
                    $urls[] = [$base, now()];
                    $urls[] = ["{$base}/properties", now()];
                    $urls[] = ["{$base}/projects", now()];
                    $urls[] = ["{$base}/developers", now()];
                    $urls[] = ["{$base}/agencies", now()];
                    foreach (City::where('country_id', $c->id)->where('is_active', true)->get() as $city) {
                        $urls[] = ["{$base}/city/" . $city->slugFor($l), null];
                    }
                    foreach (Developer::where('country_id', $c->id)->where('is_active', true)->get() as $d) {
                        $urls[] = ["{$base}/properties/" . ($d->isAgency() ? 'agencies' : 'developers') . "/{$d->slug}", $d->updated_at];
                    }
                    Property::visible()->where('country_id', $c->id)->select('id', 'slug', 'updated_at')
                        ->chunk(1000, function ($chunk) use (&$urls, $base) {
                            foreach ($chunk as $p) {
                                $urls[] = ["{$base}/property/{$p->id}-{$p->slug}", $p->updated_at];
                            }
                        });
                    foreach (Project::visible()->where('country_id', $c->id)->select('id', 'slug', 'updated_at')->get() as $p) {
                        $urls[] = ["{$base}/project/{$p->id}-{$p->slug}", $p->updated_at];
                    }
                    foreach (Post::published()->where('locale', $l)->get(['slug', 'updated_at']) as $p) {
                        $urls[] = ["{$base}/blog/{$p->slug}", $p->updated_at];
                    }
                }
            }
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            foreach ($urls as [$loc, $mod]) {
                $out .= '<url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . $mod->toDateString() . '</lastmod>' : '') . '</url>';
            }

            return $out . '</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
