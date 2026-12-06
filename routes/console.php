<?php

use App\Jobs\StartScrapeRun;
use App\Models\ScrapeRun;
use App\Models\ScrapeSource;
use App\Scraping\ScrapeRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| cPanel needs exactly ONE cron job, every minute:
|   * * * * * cd /home/USER/learnician && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
| Everything below hangs off that.
*/

Artisan::command('scrape:due', function () {
    $due = ScrapeSource::where('is_active', true)->get()->filter->isDue();
    foreach ($due as $source) {
        StartScrapeRun::dispatch($source->id);
        $this->info("Queued: {$source->name}");
    }
    // Runs stuck as "running" for >6h (worker killed by the host) are closed so they don't block.
    ScrapeRun::where('status', 'running')->where('started_at', '<', now()->subHours(6))
        ->update(['status' => 'failed', 'finished_at' => now()]);
})->purpose('Queue scrape runs for sources that are due');

Artisan::command('scrape:run {source : ID of the scrape source} {--queue : Queue instead of running now}', function (ScrapeRunner $runner) {
    $source = ScrapeSource::findOrFail($this->argument('source'));
    if ($this->option('queue')) {
        StartScrapeRun::dispatch($source->id);
        $this->info('Queued.');

        return;
    }
    $run = $runner->runSync($source, fn ($r) => $this->line("  fetched {$r->pages_fetched}/{$r->urls_found}, new {$r->items_new}, errors {$r->errors_count}"));
    $this->table(['status', 'found', 'fetched', 'new', 'updated', 'missing', 'deactivated', 'errors'], [[
        $run->status, $run->urls_found, $run->pages_fetched, $run->items_new, $run->items_updated, $run->items_missing, $run->items_deactivated, $run->errors_count,
    ]]);
})->purpose('Run one scrape source now');

Artisan::command('admin:create {email} {--name=Admin}', function () {
    $password = $this->secret('Password (min 8 chars)');
    if (strlen((string) $password) < 8) {
        $this->error('Password is too short.');

        return 1;
    }
    $user = \App\Models\User::updateOrCreate(
        ['email' => $this->argument('email')],
        ['name' => $this->option('name'), 'password' => $password, 'is_admin' => true],
    );
    $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated') . " admin: {$user->email}");
})->purpose('Create an admin user or reset its password');

Artisan::command('listings:delete-gone', function (\App\Scraping\Applier $applier) {
    // One-off cleanup: listings that were marked "off_market" by the older scraper rule
    // (vanished from the developer site) are deleted now, with 301 redirects to the developer.
    $n = 0;
    foreach (\App\Models\ScrapedItem::where('is_gone', true)->whereNotNull('target_id')->get() as $item) {
        if ($t = $item->target) {
            $applier->removeGone($t);
            $item->target()->dissociate()->save();
            $n++;
        }
    }
    $this->info("Deleted {$n} listing(s); their URLs now redirect to the developer page.");
})->purpose('Delete listings that vanished from developer sites (301 to developer)');

Schedule::command('scrape:due')->hourly()->withoutOverlapping();
// AI rewrite of new/changed descriptions (AI_REWRITE_AUTO=true in .env)
Schedule::command('descriptions:rewrite')->hourlyAt(30)->withoutOverlapping(120)->when(fn () => config('ai.auto') && config('ai.gemini.key'));

// Shared hosting has no supervisor: drain the queue for ~55s each minute.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=2 --sleep=1')
    ->everyMinute()->withoutOverlapping(10);

Schedule::command('queue:prune-batches --hours=72')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
