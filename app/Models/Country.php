<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    use HasTranslations;

    protected $guarded = [];
    protected array $translatable = ['name', 'name_in'];
    protected $casts = ['locales' => 'array', 'is_active' => 'boolean'];

    public function cities(): HasMany { return $this->hasMany(City::class)->orderBy('sort'); }
    public function properties(): HasMany { return $this->hasMany(Property::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }

    public function supports(string $locale): bool
    {
        return in_array($locale, $this->locales ?? [], true);
    }
}
