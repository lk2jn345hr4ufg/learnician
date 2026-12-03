<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapeChange extends Model
{
    protected $guarded = [];
    protected $casts = ['diff' => 'array', 'applied' => 'boolean'];

    public function item(): BelongsTo { return $this->belongsTo(ScrapedItem::class, 'scraped_item_id'); }
}
