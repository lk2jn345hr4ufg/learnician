<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Models\Developer;
use App\Models\Post;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyType;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke()
    {
        $xml = Cache::remember('sitemap.xml', 3600, function () {
            $urls = [];
            $countries = Country::where('is_active', true)->orderBy('sort')->get();
            foreach ($countries as $c) {
                // only what has listings: a market, city, developer or type+city page without them is not worth indexing
                $available = Property::available()->where('country_id', $c->id);
                $hasListings = (clone $available)->exists();
                $cityIds = (clone $available)->whereNotNull('city_id')->distinct()->pluck('city_id')->all();
                $combos = (clone $available)->whereNotNull('property_type_id')->whereNotNull('city_id')
                    ->select('property_type_id', 'city_id')->distinct()->get();
                $types = PropertyType::whereIn('id', $combos->pluck('property_type_id')->unique())->get()->keyBy('id');
                $cities = City::where('country_id', $c->id)->where('is_active', true)->whereIn('id', $cityIds)->get()->keyBy('id');
                $devs = Developer::where('country_id', $c->id)->where('is_active', true)
                    ->where(fn ($q) => $q->whereHas('properties', fn ($p) => $p->visible())->orWhereHas('projects', fn ($p) => $p->visible()))->get();
                $hasProjects = Project::visible()->where('country_id', $c->id)->exists();

                foreach ($c->locales as $l) {
                    $base = url("{$c->code}/{$l}");
                    if ($hasListings) {
                        $urls[] = [$base, now()];
                        $urls[] = ["{$base}/properties", now()];
                        foreach ($types as $t) {
                            $urls[] = ["{$base}/properties/" . $t->slugFor($l), now()];
                        }
                        foreach ($combos as $row) {
                            if (isset($types[$row->property_type_id], $cities[$row->city_id])) {
                                $urls[] = ["{$base}/properties/" . $types[$row->property_type_id]->slugFor($l) . '/' . $cities[$row->city_id]->slugFor($l), now()];
                            }
                        }
                        foreach ($cities as $city) {
                            $urls[] = ["{$base}/city/" . $city->slugFor($l), now()];
                        }
                    }
                    $hasProjects && $urls[] = ["{$base}/projects", now()];
                    if ($devs->contains(fn ($d) => ! $d->isAgency())) {
                        $urls[] = ["{$base}/developers", now()];
                    }
                    if ($devs->contains(fn ($d) => $d->isAgency())) {
                        $urls[] = ["{$base}/agencies", now()];
                    }
                    foreach ($devs as $d) {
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
                    // Articles: each under its own market; one shown everywhere (no country) only under the first
                    // market speaking its language — the address its canonical points to.
                    $firstForLocale = $countries->first(fn ($x) => $x->supports($l));
                    $posts = Post::published()->where('locale', $l)
                        ->where(fn ($q) => $q->where('country_id', $c->id)
                            ->when($firstForLocale?->id === $c->id, fn ($q) => $q->orWhereNull('country_id')))
                        ->get(['slug', 'updated_at']);
                    foreach ($posts as $p) {
                        $urls[] = ["{$base}/blog/{$p->slug}", $p->updated_at];
                    }
                }
            }
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            $seen = [];
            foreach ($urls as [$loc, $mod]) {
                if (isset($seen[$loc])) {
                    continue;
                }
                $seen[$loc] = true;
                $out .= '<url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . $mod->toDateString() . '</lastmod>' : '') . '</url>';
            }

            return $out . '</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
