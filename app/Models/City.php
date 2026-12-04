<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class City extends Model
{
    use HasLocalizedSlug, HasTranslations;

    protected $guarded = [];
    protected array $translatable = ['name', 'slug', 'seo_text', 'name_in'];
    protected $casts = ['aliases' => 'array', 'is_active' => 'boolean'];

    public function country(): BelongsTo { return $this->belongsTo(Country::class); }
    public function properties(): HasMany { return $this->hasMany(Property::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
}
