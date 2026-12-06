<?php

namespace App\Scraping;

use App\Jobs\FinishScrapeRun;
use App\Jobs\ScrapeUrls;
use App\Models\ScrapeChange;
use App\Models\ScrapedItem;
use App\Models\ScrapeRun;
use App\Models\ScrapeSource;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * One crawl of a source:  start() discovers URLs → processUrls() scrapes them in chunks
 * (queued, so it fits shared-hosting cron limits) → finish() marks vanished listings.
 */
class ScrapeRunner
{
    public const CHUNK = 5;

    public function __construct(
        private Discovery $discovery,
        private Fetcher $fetcher,
        private Extractor $extractor,
        private Applier $applier,
    ) {}

    /** Queue a full run. Returns the run record. */
    public function dispatch(ScrapeSource $source): ScrapeRun
    {
        $run = $this->start($source);
        if ($run->status === 'failed') {
            return $run;
        }
        $urls = $run->getAttribute('_urls');
        $jobs = array_map(fn ($chunk) => new ScrapeUrls($run->id, $chunk), array_chunk($urls, self::CHUNK));
        if (! $jobs) {
            $this->finish($run);

            return $run;
        }
        $runId = $run->id;
        Bus::batch($jobs)
            ->name("scrape:{$source->id}:{$run->id}")
            ->allowFailures()
            ->finally(fn () => FinishScrapeRun::dispatch($runId))
            ->dispatch();

        return $run;
    }

    /** Run everything in this process (CLI / tests). */
    public function runSync(ScrapeSource $source, ?callable $progress = null): ScrapeRun
    {
        $run = $this->start($source);
        if ($run->status !== 'failed') {
            foreach (array_chunk($run->getAttribute('_urls'), self::CHUNK) as $chunk) {
                $this->processUrls($run, $chunk);
                $progress && $progress($run->fresh());
                if (self::isCancelled($run)) {
                    return $run->fresh();          // stopped from the admin: no "missing" bookkeeping for a partial run
                }
            }
            $this->finish($run);
        }

        return $run->fresh();
    }

    public function start(ScrapeSource $source): ScrapeRun
    {
        $run = $source->runs()->create(['status' => 'running', 'started_at' => now()]);
        $source->update(['last_run_at' => now(), 'last_status' => 'running']);

        try {
            $found = $this->discovery->discover($source->discovery ?? [], $source->base_url);
            foreach ($found['log'] as $line) {
                $run->addLog($line);
            }
            // Filters were tightened? Pending items whose URL no longer matches are rejected.
            $rejected = 0;
            foreach ($source->items()->where('state', 'pending')->get(['id', 'url']) as $old) {
                if (! $this->discovery->matches($old->url, $source->discovery ?? [])) {
                    $old->update(['state' => 'rejected']);
                    $rejected++;
                }
            }
            if ($rejected) {
                $run->addLog("{$rejected} pending item(s) no longer match the URL filters — rejected");
            }
            $run->urls_found = count($found['urls']);
            $run->save();
            $run->setAttribute('_urls', $found['urls']);
        } catch (\Throwable $e) {
            $run->addLog('Discovery failed: ' . $e->getMessage());
            $run->fill(['status' => 'failed', 'finished_at' => now(), 'errors_count' => 1])->save();
            $source->update(['last_status' => 'failed']);
        }

        return $run;
    }

    /** @param list<string> $urls */
    public function processUrls(ScrapeRun $run, array $urls): void
    {
        $source = $run->source;
        foreach ($urls as $url) {
            if (self::isCancelled($run)) {
                return;
            }
            try {
                $page = $this->fetcher->get($url);
                $data = $this->extractor->extract($page['body'], $url, $source->extraction ?? []);
                $this->store($source, $run, $url, $data);
                $this->bump($run, 'pages_fetched');
            } catch (ScrapeException $e) {
                // 404/410 just means "not seen" — finish() will count it as missing.
                $this->bump($run, $e->isNotFound() ? 'pages_fetched' : 'errors_count');
                $this->appendLog($run, "{$url}: {$e->getMessage()}");
                ScrapedItem::where('scrape_source_id', $source->id)->where('url_hash', sha1($url))->update(['last_error' => $e->getMessage()]);
            } catch (\Throwable $e) {
                $this->bump($run, 'errors_count');
                $this->appendLog($run, "{$url}: " . class_basename($e) . ': ' . $e->getMessage());
                report($e);
            }
        }
    }

    public function store(ScrapeSource $source, ScrapeRun $run, string $url, array $data): ScrapedItem
    {
        $hash = self::hash($data);
        $item = ScrapedItem::firstOrNew(['scrape_source_id' => $source->id, 'url_hash' => sha1($url)]);
        $now = now();

        if (! $item->exists) {
            // Already-sold units aren't worth a moderator's time (source option "skip_sold", on by default).
            $sold = str_contains(strtolower((string) ($data['sale_status'] ?? '')), 'sold');
            $state = $sold && ($source->defaults['skip_sold'] ?? true) ? 'rejected' : 'pending';
            // Agencies resell developers' projects: skip ones already in the catalog (source option "skip_known_projects").
            $note = null;
            if ($state === 'pending' && $source->entity === 'project' && ($source->defaults['skip_known_projects'] ?? false)
                && ($dup = self::knownProject($source, (string) ($data['title'] ?? '')))) {
                $state = 'rejected';
                $note = "Already in the catalog: project #{$dup->id} \"{$dup->tr('name')}\"" . ($dup->developer ? " by {$dup->developer->name}" : '');
            }
            $item->fill([
                'url' => $url, 'state' => $state, 'data' => $data, 'data_hash' => $hash, 'last_error' => $note,
                'first_seen_at' => $now, 'last_seen_at' => $now, 'last_seen_run_id' => $run->id, 'last_changed_at' => $now,
            ])->save();
            $item->changes()->create(['scrape_run_id' => $run->id, 'type' => 'new', 'diff' => null]);
            $this->bump($run, 'items_new');

            return $item;
        }

        $item->fill(['last_seen_at' => $now, 'last_seen_run_id' => $run->id, 'missing_count' => 0,
            'last_error' => $item->state === 'rejected' ? $item->last_error : null]);

        if ($item->is_gone) {
            $item->is_gone = false;
            $applied = false;
            if ($item->target && $source->auto_apply_updates) {
                $this->applier->restore($item->target);
                $applied = true;
            } elseif (! $item->target && $item->state === 'approved') {
                // Its listing was deleted when it vanished — back to moderation to publish it again.
                $item->state = 'pending';
            }
            $item->changes()->create(['scrape_run_id' => $run->id, 'type' => 'returned', 'applied' => $applied]);
        }

        if ($item->data_hash !== $hash) {
            $diff = self::diff($item->data ?? [], $data);
            $item->fill(['data' => $data, 'data_hash' => $hash, 'last_changed_at' => $now]);
            if ($diff && $item->state === 'approved' && $item->target) {
                $applied = false;
                if ($source->auto_apply_updates) {
                    $this->applier->applyDiff($item->target, $diff, $source);
                    $applied = true;
                } else {
                    $item->pending_changes = array_merge($item->pending_changes ?? [], $diff);
                }
                $item->changes()->create(['scrape_run_id' => $run->id, 'type' => 'updated', 'diff' => $diff, 'applied' => $applied]);
                $this->bump($run, 'items_updated');
            }
        }
        $item->save();

        return $item;
    }

    /** A project of another developer with the same name ("Velaro Homes" = "Velaro"), if any. */
    public static function knownProject(ScrapeSource $source, string $title): ?\App\Models\Project
    {
        $key = self::projectKey($title);
        if ($key === '') {
            return null;
        }

        return \App\Models\Project::with('developer')->where('country_id', $source->country_id)
            ->where(fn ($q) => $q->whereNull('developer_id')->orWhere('developer_id', '!=', $source->developer_id))
            ->get()->first(fn ($p) => collect((array) $p->name)->contains(fn ($n) => self::projectKey((string) $n) === $key));
    }

    /** "The Velaro Homes" → "velaro": lower-case, no generic words, letters/digits only. */
    public static function projectKey(string $name): string
    {
        $s = mb_strtolower(\Illuminate\Support\Str::ascii($name));
        $s = preg_replace('/\b(the|homes?|residences?|residential|villas?|village|resort|project|complex|apartments?|by\s+\w+)\b/u', ' ', $s);

        return preg_replace('/[^a-z0-9]+/', '', $s);
    }

    /** Stopped from the admin? (checked between pages; cheap single-column query) */
    public static function isCancelled(ScrapeRun $run): bool
    {
        return ScrapeRun::whereKey($run->id)->value('status') === 'cancelled';
    }

    /**
     * Stop a running scrape: queued pages are dropped, the page being fetched finishes, nothing is marked missing
     * (a partial run must never take listings off the site).
     */
    public function cancel(ScrapeRun $run, string $by = 'admin'): void
    {
        if ($run->status !== 'running') {
            return;
        }
        $run->update(['status' => 'cancelled', 'finished_at' => now()]);
        $this->appendLog($run, "Stopped by {$by} after {$run->pages_fetched} of {$run->urls_found} pages. Nothing was marked as missing.");
        $run->source?->update(['last_status' => 'cancelled']);

        // queued pages of this run: cancel the batch (its jobs return immediately)
        try {
            $batchId = \Illuminate\Support\Facades\DB::table('job_batches')->where('name', "scrape:{$run->scrape_source_id}:{$run->id}")->value('id');
            if ($batchId && ($batch = Bus::findBatch($batchId))) {
                $batch->cancel();
            }
        } catch (\Throwable) {
            // no batches table (sync runs) — the status check is enough
        }
    }

    public function finish(ScrapeRun $run): void
    {
        $run->refresh();
        $source = $run->source;

        $previous = $source->runs()->where('id', '<', $run->id)->whereIn('status', ['success', 'partial'])->first();
        $tooFew = $previous && $previous->urls_found > 0 && $run->urls_found < $previous->urls_found * config('scraper.min_found_ratio');
        $tooManyErrors = $run->urls_found > 0 && $run->errors_count > $run->urls_found * 0.3;

        if ($run->urls_found === 0 || $tooFew || $tooManyErrors) {
            $this->appendLog($run, 'Safety stop: not marking anything as missing (found ' . $run->urls_found
                . ($previous ? ", previous {$previous->urls_found}" : '') . ", errors {$run->errors_count}).");
            $status = $run->urls_found === 0 ? 'failed' : 'partial';
        } else {
            $missing = ScrapedItem::where('scrape_source_id', $source->id)
                ->where('is_gone', false)
                ->where(fn ($q) => $q->whereNull('last_seen_run_id')->orWhere('last_seen_run_id', '!=', $run->id))
                ->get();
            foreach ($missing as $item) {
                $item->missing_count++;
                $this->bump($run, 'items_missing');
                if ($item->missing_count >= $source->missing_threshold) {
                    $item->is_gone = true;
                    $target = $item->target;
                    if ($target) {
                        $this->applier->removeGone($target);
                        $item->target()->dissociate();
                    }
                    $item->changes()->create([
                        'scrape_run_id' => $run->id, 'type' => 'gone', 'applied' => (bool) $target,
                        'diff' => $target ? ['deleted' => ['old' => $target->getMorphClass() . ' #' . $target->id, 'new' => null]] : null,
                    ]);
                    $this->bump($run, 'items_deactivated');
                }
                $item->save();
            }
            $status = $run->errors_count ? 'partial' : 'success';
        }

        $run->refresh();
        $run->fill(['status' => $status, 'finished_at' => now()])->save();
        $source->update(['last_status' => $status]);
    }

    public static function hash(array $data): string
    {
        unset($data['source_url']);
        ksort($data);

        return sha1(json_encode($data));
    }

    /** @return array<string, array{old:mixed,new:mixed}> */
    public static function diff(array $old, array $new): array
    {
        $diff = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
            if ($k === 'source_url') {
                continue;
            }
            $o = $old[$k] ?? null;
            $n = $new[$k] ?? null;
            if (is_numeric($o) && is_numeric($n) ? (float) $o !== (float) $n : $o !== $n) {
                $diff[$k] = ['old' => $o, 'new' => $n];
            }
        }

        return $diff;
    }

    private function bump(ScrapeRun $run, string $column): void
    {
        DB::table('scrape_runs')->where('id', $run->id)->increment($column);
    }

    private function appendLog(ScrapeRun $run, string $line): void
    {
        $line = now()->format('H:i:s') . ' ' . mb_substr($line, 0, 500);
        $quoted = DB::getPdo()->quote("\n" . $line);
        $expr = DB::getDriverName() === 'sqlite' ? "COALESCE(log, '') || {$quoted}" : "CONCAT(COALESCE(log, ''), {$quoted})";
        DB::table('scrape_runs')->where('id', $run->id)->update(['log' => DB::raw($expr)]);
    }
}
