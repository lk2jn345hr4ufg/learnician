<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

/**
 * Key/value settings from the admin. They override config at boot (see applyToConfig):
 *   ai.gemini.key (encrypted) · ai.gemini.model · ai.gemini.price_input/output · ai.gemini.temperature · ai.auto · ai.batch
 */
class Setting extends Model
{
    public const CACHE_KEY = 'settings.all';
    public const SECRET = ['ai.gemini.key'];

    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public static function all_(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::all_()[$key] ?? null;
        if ($v === null) {
            return $default;
        }
        if (in_array($key, self::SECRET, true)) {
            try {
                return Crypt::decryptString($v);
            } catch (\Throwable) {
                return $default;          // APP_KEY changed → secret can't be read, enter it again
            }
        }

        return json_decode($v, true) ?? $v;
    }

    public static function put(string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            static::whereKey($key)->delete();
        } else {
            static::updateOrCreate(['key' => $key], [
                'value' => in_array($key, self::SECRET, true) ? Crypt::encryptString((string) $value) : json_encode($value),
            ]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** Admin values win over .env/config. Silent on a fresh install (no table yet). */
    public static function applyToConfig(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }
            foreach (array_keys(self::all_()) as $key) {
                $value = self::get($key);
                if ($value !== null && $value !== '') {
                    config([$key => $value]);
                }
            }
        } catch (\Throwable) {
            // DB not reachable yet (install, migrate) — keep config as is
        }
    }
}
