<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapeRun extends Model
{
    protected $guarded = [];
    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function source(): BelongsTo { return $this->belongsTo(ScrapeSource::class, 'scrape_source_id'); }

    public function addLog(string $line): void
    {
        $this->log = ltrim(($this->attributes['log'] ?? '') . "\n" . now()->format('H:i:s') . ' ' . $line);
    }
}
