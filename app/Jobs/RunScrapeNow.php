<?php

namespace App\Jobs;

use App\Models\ScrapeSource;
use App\Scraping\ScrapeRunner;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * "Run now" from the admin: runs the whole scrape in the same PHP process right after the
 * response is sent, so it works without a queue worker (locally, or before cron is set up).
 */
class RunScrapeNow
{
    use Dispatchable;

    public function __construct(public int $sourceId) {}

    public function handle(ScrapeRunner $runner): void
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        if ($source = ScrapeSource::find($this->sourceId)) {
            $runner->runSync($source);
        }
    }
}
