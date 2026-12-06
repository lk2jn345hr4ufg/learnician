<?php

namespace App\Models;

use App\Models\Concerns\HasAiDescription;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\Listable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Project extends Model
{
    use HasTranslations, Listable, HasAiDescription;

    protected $guarded = [];
    protected array $translatable = ['name', 'description', 'meta_title', 'meta_description'];
    protected $casts = [
        'images' => 'array', 'amenities' => 'array', 'nearby' => 'array',
        'is_featured' => 'boolean', 'completion_date' => 'date',
        'published_at' => 'datetime', 'off_market_at' => 'datetime',
        'price_from' => 'decimal:2', 'price_to' => 'decimal:2', 'area_plot' => 'decimal:2',
    ];

    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function developer(): BelongsTo { return $this->belongsTo(Developer::class); }
    public function city(): BelongsTo { return $this->belongsTo(City::class); }
    public function type(): BelongsTo { return $this->belongsTo(PropertyType::class, 'property_type_id'); }
    public function properties(): HasMany { return $this->hasMany(Property::class); }
    public function scrapedItem(): MorphOne { return $this->morphOne(ScrapedItem::class, 'target'); }

    /** Set before delete() to record why (e.g. 'gone_from_source'). */
    public ?string $deleteReason = null;

    protected static function booted(): void
    {
        static::deleting(fn (self $m) => DeletedListing::remember($m, $m->deleteReason ?? 'manual'));
    }

    public function routeSlug(): string { return $this->id . '-' . $this->slug; }

    /** Recalculate price range / bedrooms from units. */
    public function refreshAggregates(): void
    {
        $units = $this->properties()->where('sale_status', '!=', 'off_market')->get();
        if ($units->isEmpty()) {
            return;
        }
        $this->forceFill([
            'price_from' => $units->min('price'),
            'price_to' => $units->max('price'),
            'bedrooms_min' => $units->min('bedrooms'),
            'bedrooms_max' => $units->max('bedrooms'),
        ])->save();
    }
}
