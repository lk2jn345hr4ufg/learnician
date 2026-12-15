<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $guarded = [];
    protected $casts = ['published_at' => 'datetime'];

    public function scopePublished(Builder $q): Builder
    {
        return $q->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** Published translations in other languages (same translation_group), keyed by locale. */
    public function translations(): \Illuminate\Support\Collection
    {
        if (! $this->translation_group) {
            return collect();
        }

        return static::published()->where('translation_group', $this->translation_group)->where('id', '!=', $this->id)
            ->get()->keyBy('locale');
    }

    public function url(?string $country = null): string
    {
        return url(($country ?? request()->route('country') ?? 'cyprus') . '/' . $this->locale . '/blog/' . $this->slug);
    }
}
