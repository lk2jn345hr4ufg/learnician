<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Log of one Gemini call (tokens → cost in the admin). */
class AiRewrite extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    public function subject(): MorphTo { return $this->morphTo(); }

    public function cost(): float
    {
        return ($this->input_tokens * config('ai.gemini.price_input') + $this->output_tokens * config('ai.gemini.price_output')) / 1_000_000;
    }
}
