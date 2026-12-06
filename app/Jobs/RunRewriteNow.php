<?php

namespace App\Jobs;

use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Artisan;

/** Admin "Run now": one batch after the response is sent (no queue worker needed). */
class RunRewriteNow
{
    use Dispatchable;

    public function __construct(public string $type = 'all', public ?string $id = null) {}

    public function handle(): void
    {
        @set_time_limit(0);
        Artisan::call('descriptions:rewrite', array_filter(['--type' => $this->type, '--id' => $this->id]));
    }
}
