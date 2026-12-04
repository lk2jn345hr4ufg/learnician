<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Listable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Property extends Model
{
    use HasTranslations, Listable;

    protected $guarded = [];
    protected array $translatable = ['title', 'description', 'meta_title', 'meta_description'];
    protected $casts = [
        'images' => 'array', 'features' => 'array', 'nearby' => 'array',
        'is_featured' => 'boolean', 'completion_date' => 'date',
        'published_at' => 'datetime', 'off_market_at' => 'datetime',
        'price' => 'decimal:2', 'area_covered' => 'decimal:2',
        'area_veranda' => 'decimal:2', 'area_plot' => 'decimal:2', 'vat_rate' => 'decimal:2',
    ];

    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function developer(): BelongsTo { return $this->belongsTo(Developer::class); }
    public function city(): BelongsTo { return $this->belongsTo(City::class); }
    public function type(): BelongsTo { return $this->belongsTo(PropertyType::class, 'property_type_id'); }
    public function scrapedItem(): MorphOne { return $this->morphOne(ScrapedItem::class, 'target'); }

    /** Set before delete() to record why (e.g. 'gone_from_source'). */
    public ?string $deleteReason = null;

    protected static function booted(): void
    {
        static::deleting(fn (self $m) => DeletedListing::remember($m, $m->deleteReason ?? 'manual'));
    }

    public function routeSlug(): string { return $this->id . '-' . $this->slug; }
}
