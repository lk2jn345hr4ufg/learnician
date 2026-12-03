<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Shared scopes for things shown in the public catalog (projects, properties). */
trait Listable
{
    public function scopePublished(Builder $q): Builder
    {
        return $q->where($this->getTable() . '.status', 'published');
    }

    /** Published and still on the market. */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->published()->where($this->getTable() . '.sale_status', '!=', 'off_market');
    }

    public function mainImage(): ?string
    {
        $images = $this->images ?? [];

        return $images[0] ?? null;
    }

    public function isOffMarket(): bool
    {
        return $this->sale_status === 'off_market';
    }
}
