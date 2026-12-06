<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\Property;
use App\Support\DescriptionRewriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Rewrite a few listings ("project:12", "property:345") on the queue. */
class RewriteListings implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public array $refs) {}

    public function handle(DescriptionRewriter $ai): void
    {
        foreach ($this->refs as $ref) {
            [$type, $id] = explode(':', $ref, 2);
            $m = ($type === 'project' ? Project::class : Property::class)::find($id);
            if ($m && ! $m->ai_locked) {
                $r = $ai->rewrite($m);
                // the key/model is rejected: no point burning through the rest
                if (! $r['ok'] && preg_match('/HTTP (400|401|403)\b/', $r['error'])) {
                    $this->fail(new \RuntimeException($r['error']));

                    return;
                }
            }
        }
    }
}
