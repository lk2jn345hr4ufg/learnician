<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedSlug;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyType extends Model
{
    use HasLocalizedSlug, HasTranslations;

    protected $guarded = [];
    protected array $translatable = ['name', 'slug'];
    protected $casts = ['aliases' => 'array'];

    public function properties(): HasMany { return $this->hasMany(Property::class); }
}
