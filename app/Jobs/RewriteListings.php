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

    public int $queuedAt;

    public function __construct(public array $refs)
    {
        $this->queuedAt = now()->timestamp;
    }

    /** "Stop" in the admin sets this timestamp; jobs queued before it skip the rest of their work. */
    public const STOP_KEY = 'ai.rewrite.stopped_at';

    public static function stoppedSince(int $since): bool
    {
        return (int) \Illuminate\Support\Facades\Cache::get(self::STOP_KEY, 0) >= $since;
    }

    public function handle(DescriptionRewriter $ai): void
    {
        foreach ($this->refs as $ref) {
            if (self::stoppedSince($this->queuedAt)) {
                return;
            }
            [$type, $id] = explode(':', $ref, 2);
            $m = ($type === 'project' ? Project::class : Property::class)::find($id);
            if ($m && ! $m->ai_locked) {
                $r = $ai->rewrite($m);
                // the key/model is rejected: no point burning through the rest
                if (! $r['ok'] && preg_match('/HTTP (400|401|403)\b/', $r['error'])) {
                    $this->fail(new \RuntimeException($r['error']));

                    return;
                }
                // still rate-limited after the retries: this listing and the rest go back on the queue for later
                if (! $r['ok'] && str_contains($r['error'], 'HTTP 429')) {
                    $rest = array_slice($this->refs, array_search($ref, $this->refs, true));
                    $delay = str_contains($r['error'], 'daily quota') ? now()->addHours(2) : now()->addMinutes(3);
                    self::dispatch($rest)->delay($delay);

                    return;
                }
            }
        }
    }
}
