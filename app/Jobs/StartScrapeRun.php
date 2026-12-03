<?php

namespace App\Jobs;

use App\Models\ScrapeSource;
use App\Scraping\ScrapeRunner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StartScrapeRun implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public int $sourceId) {}

    public function uniqueId(): string { return (string) $this->sourceId; }

    public function handle(ScrapeRunner $runner): void
    {
        $source = ScrapeSource::find($this->sourceId);
        if ($source && $source->is_active) {
            $runner->dispatch($source);
        }
    }
}
