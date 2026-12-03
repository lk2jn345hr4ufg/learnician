<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Scraping\ScrapeRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FinishScrapeRun implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $runId) {}

    public function handle(ScrapeRunner $runner): void
    {
        $run = ScrapeRun::find($this->runId);
        if ($run && $run->status === 'running') {
            $runner->finish($run);
        }
    }
}
