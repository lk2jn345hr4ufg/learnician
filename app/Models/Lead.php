<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Lead extends Model
{
    protected $guarded = [];
    protected $casts = ['is_handled' => 'boolean'];

    public function subject(): MorphTo { return $this->morphTo(); }
}
