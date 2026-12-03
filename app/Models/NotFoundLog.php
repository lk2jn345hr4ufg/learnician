<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NotFoundLog extends Model
{
    protected $guarded = [];
    protected $casts = ['is_ignored' => 'boolean', 'last_seen_at' => 'datetime'];

    public static function record(string $path, ?string $referer): void
    {
        $path = mb_substr($path, 0, 1000);
        $hash = sha1($path);
        $updated = DB::table('not_found_logs')->where('path_hash', $hash)->update([
            'hits' => DB::raw('hits + 1'), 'last_seen_at' => now(), 'updated_at' => now(),
            'referer' => $referer ? mb_substr($referer, 0, 1000) : DB::raw('referer'),
        ]);
        if (! $updated) {
            try {
                static::create(['path' => $path, 'path_hash' => $hash, 'hits' => 1, 'referer' => $referer ? mb_substr($referer, 0, 1000) : null, 'last_seen_at' => now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // created by a parallel request — fine
            }
        }
    }
}
