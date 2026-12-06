<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\Property;
use App\Support\DescriptionRewriter;
use Illuminate\Console\Command;

class RewriteDescriptions extends Command
{
    protected $signature = 'descriptions:rewrite
        {--type=all : all | project | property}
        {--limit= : max listings this run (default AI_REWRITE_BATCH)}
        {--id= : one listing, e.g. project:12 or property:345 (rewrites even if unchanged)}
        {--developer= : only this developer/agency (slug or id), all its listings}
        {--force : also rewrite listings that were rewritten before (locked ones are never touched)}
        {--dry-run : only list what would be rewritten}';

    protected $description = 'Rewrite new/changed listing descriptions with Gemini into every market language';

    public function handle(DescriptionRewriter $ai): int
    {
        if ($id = $this->option('id')) {
            [$type, $key] = array_pad(explode(':', $id, 2), 2, null);
            $m = ($type === 'project' ? Project::class : Property::class)::find($key);
            if (! $m) {
                $this->error("Not found: {$id}");

                return self::FAILURE;
            }
            $items = collect([$m]);
        } else {
            $developerId = null;
            if ($dev = $this->option('developer')) {
                $developerId = \App\Models\Developer::where('slug', $dev)->value('id') ?? (\App\Models\Developer::find((int) $dev)?->id);
                if (! $developerId) {
                    $this->error("Developer not found: {$dev}");

                    return self::FAILURE;
                }
            }
            $limit = $this->option('limit') ? (int) $this->option('limit') : ($developerId ? 100000 : null);
            $items = $ai->candidates($this->option('type'), $limit, $developerId, (bool) $this->option('force'));
        }

        $this->info($items->count() . ' listing(s) to rewrite with ' . config('ai.gemini.model'));
        if ($this->option('dry-run') || $items->isEmpty()) {
            $items->each(fn ($m) => $this->line('  ' . $m->getMorphClass() . ':' . $m->id . '  ' . ($m->tr('name') ?? $m->tr('title'))));

            return self::SUCCESS;
        }
        if (! $ai->enabled()) {
            $this->error('GEMINI_API_KEY is not set in .env');

            return self::FAILURE;
        }

        $ok = $fail = $in = $out = 0;
        $startedAt = now()->timestamp;
        foreach ($items as $m) {
            if (\App\Jobs\RewriteListings::stoppedSince($startedAt)) {
                $this->warn('Stopped from the admin.');
                break;
            }
            $r = $ai->rewrite($m);
            $label = $m->getMorphClass() . ':' . $m->id;
            if ($r['ok']) {
                $ok++;
                $in += $r['input_tokens'];
                $out += $r['output_tokens'];
                $this->line("  ✓ {$label}  " . implode(',', array_keys($r['texts'])));
            } else {
                $fail++;
                $this->warn("  ✗ {$label}  {$r['error']}");
                if (str_contains($r['error'], 'HTTP 429')) {
                    $this->error('Gemini keeps saying "too many requests" — stopping this batch; the rest is picked up next time. Lower "Requests per minute" in the admin.');
                    break;
                }
                if (str_contains($r['error'], 'HTTP 4') && ! str_contains($r['error'], 'HTTP 429')) {
                    $this->error('Stopping: the API rejects the requests (key/model?).');
                    break;
                }
            }
        }
        $cost = ($in * config('ai.gemini.price_input') + $out * config('ai.gemini.price_output')) / 1_000_000;
        $this->info(sprintf('Done: %d ok, %d failed, %d+%d tokens ≈ $%.4f', $ok, $fail, $in, $out, $cost));

        return $fail && ! $ok ? self::FAILURE : self::SUCCESS;
    }
}
