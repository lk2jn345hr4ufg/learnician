<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Admin-edited meta template; an empty field falls back to config/seo.php. */
class MetaTemplate extends Model
{
    public const CACHE_KEY = 'meta_templates';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** ['property.en' => ['title' => …, 'description' => …], …] */
    public static function map(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::all()
            ->mapWithKeys(fn (self $t) => [$t->page_type . '.' . $t->locale => ['title' => $t->title, 'description' => $t->description]])
            ->all());
    }
}
