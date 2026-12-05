<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Developer extends Model
{
    use HasTranslations;

    protected $guarded = [];
    protected array $translatable = ['description'];
    protected $casts = ['is_active' => 'boolean'];

    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
    public function properties(): HasMany { return $this->hasMany(Property::class); }
    public function scrapeSources(): HasMany { return $this->hasMany(ScrapeSource::class); }

    public const KINDS = ['developer' => 'Developer', 'agency' => 'Agency'];

    public function isAgency(): bool
    {
        return $this->kind === 'agency';
    }

    /** Public page: /properties/developers/{slug} or /properties/agencies/{slug}. */
    public function url(): string
    {
        return route($this->isAgency() ? 'agency' : 'developer', $this->slug);
    }

    public function scopeDevelopers($q) { return $q->where('kind', '!=', 'agency'); }
    public function scopeAgencies($q) { return $q->where('kind', 'agency'); }
}
