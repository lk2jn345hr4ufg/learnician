<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScrapeSource extends Model
{
    protected $guarded = [];
    protected $casts = [
        'discovery' => 'array', 'extraction' => 'array', 'defaults' => 'array',
        'auto_apply_updates' => 'boolean', 'is_active' => 'boolean', 'last_run_at' => 'datetime',
    ];

    public function developer(): BelongsTo { return $this->belongsTo(Developer::class); }
    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function runs(): HasMany { return $this->hasMany(ScrapeRun::class)->latest('id'); }
    public function items(): HasMany { return $this->hasMany(ScrapedItem::class); }

    public function isDue(): bool
    {
        return $this->is_active
            && (! $this->last_run_at || $this->last_run_at->lte(now()->subHours($this->interval_hours)));
    }
}
