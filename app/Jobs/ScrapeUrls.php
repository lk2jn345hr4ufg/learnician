<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Scraping\ScrapeRunner;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScrapeUrls implements ShouldQueue
{
    use Batchable, Queueable;

    public int $timeout = 300;
    public int $tries = 2;

    /** @param list<string> $urls */
    public function __construct(public int $runId, public array $urls) {}

    public function handle(ScrapeRunner $runner): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }
        $run = ScrapeRun::find($this->runId);
        if ($run) {
            $runner->processUrls($run, $this->urls);
        }
    }
}
