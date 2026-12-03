<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ScrapedItem extends Model
{
    protected $guarded = [];
    protected $casts = [
        'data' => 'array', 'pending_changes' => 'array', 'is_gone' => 'boolean',
        'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'last_changed_at' => 'datetime',
    ];

    public function source(): BelongsTo { return $this->belongsTo(ScrapeSource::class, 'scrape_source_id'); }
    public function target(): MorphTo { return $this->morphTo(); }
    public function changes(): HasMany { return $this->hasMany(ScrapeChange::class)->latest('id'); }
}
