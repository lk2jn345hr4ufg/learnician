<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** For models whose `slug` is a JSON column with one slug per locale (cities, property types). */
trait HasLocalizedSlug
{
    public function slugFor(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $slugs = $this->slug ?? [];

        return $slugs[$locale] ?? $slugs['en'] ?? (reset($slugs) ?: Str::slug($this->tr('name', 'en')));
    }

    /** Find by slug in the given locale, falling back to any locale (old links keep working). */
    public function scopeWhereSlug(Builder $q, string $slug, ?string $locale = null): Builder
    {
        return $q->where(function (Builder $q) use ($slug, $locale) {
            if ($locale) {
                $q->where("slug->{$locale}", $slug);
            }
            foreach (['en', 'uk', 'ru'] as $l) {
                $q->orWhere("slug->{$l}", $slug);
            }
        });
    }
}
