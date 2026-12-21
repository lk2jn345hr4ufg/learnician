<?php

namespace App\Support;

use App\Models\AiRewrite;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Rewrites a listing's original description into an original text in every language of its market,
 * with one Gemini call per listing (structured JSON output: {"en": "<p>…</p>", "uk": …}).
 */
class DescriptionRewriter
{
    private const LANGUAGE_NAMES = ['en' => 'English', 'uk' => 'Ukrainian', 'ru' => 'Russian', 'he' => 'Hebrew'];

    /** Models that answered 404 in this process (not retried). */
    private array $dead = [];

    /** Test hook: how to wait (sleep in production). */
    public static $sleeper = null;

    private function call(string $model, array $payload): \Illuminate\Http\Client\Response
    {
        $url = rtrim(config('ai.gemini.endpoint'), '/') . "/models/{$model}:generateContent";
        $attempts = max(1, (int) config('ai.gemini.retries', 4));

        for ($i = 1; ; $i++) {
            $this->throttle();
            try {
                $response = Http::timeout(config('ai.gemini.timeout', 90))
                    ->withHeaders(['x-goog-api-key' => config('ai.gemini.key')])
                    ->post($url, $payload);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                if ($i >= $attempts) {
                    throw $e;
                }
                $this->wait(5 * $i);
                continue;
            }

            // 429 = too many requests (per-minute limit), 5xx = Google overloaded → wait and try again
            if (! in_array($response->status(), [429, 500, 502, 503, 504], true) || $i >= $attempts || self::isDailyQuota($response)) {
                return $response;
            }
            $this->wait(self::retryDelay($response) ?? min(60, 10 * 2 ** ($i - 1)));   // 10, 20, 40 s
        }
    }

    /**
     * Spread requests evenly: at most ai.gemini.rpm per minute across all workers
     * (the free tier allows only a handful; paid keys much more).
     */
    private function throttle(): void
    {
        $rpm = max(1, (int) config('ai.gemini.rpm', 10));
        $gap = 60 / $rpm;
        $lock = \Illuminate\Support\Facades\Cache::lock('gemini.throttle', 10);
        $wait = 0.0;
        try {
            $lock->block(10, function () use ($gap, &$wait) {
                $now = microtime(true);
                $next = (float) \Illuminate\Support\Facades\Cache::get('gemini.next_at', 0);
                $at = max($now, $next);
                \Illuminate\Support\Facades\Cache::put('gemini.next_at', $at + $gap, 600);
                $wait = $at - $now;
            });
        } catch (\Throwable) {
            // lock not available — go without throttling rather than fail
        }
        if ($wait > 0) {
            $this->wait($wait);
        }
    }

    private function wait(float $seconds): void
    {
        $seconds = min($seconds, 120);
        self::$sleeper ? (self::$sleeper)($seconds) : usleep((int) ($seconds * 1_000_000));
    }

    /** Google's hint: RetryInfo "retryDelay": "37s" in the error details, or a Retry-After header. */
    public static function retryDelay(\Illuminate\Http\Client\Response $r): ?float
    {
        foreach ((array) $r->json('error.details', []) as $d) {
            if (isset($d['retryDelay']) && preg_match('/^([\d.]+)s$/', (string) $d['retryDelay'], $m)) {
                return (float) $m[1] + 1;
            }
        }
        $h = $r->header('Retry-After');

        return is_numeric($h) ? (float) $h : null;
    }

    /** A daily quota (free tier "requests per day") — retrying today is pointless. */
    public static function isDailyQuota(\Illuminate\Http\Client\Response $r): bool
    {
        return $r->status() === 429 && preg_match('/per ?day|PerDay|daily/i', (string) $r->body());
    }

    /** Save the working model (and its prices) as the admin setting. */
    private function switchModel(string $model): void
    {
        $known = config('ai.models')[$model] ?? [];
        \App\Models\Setting::put('ai.gemini.model', $model);
        \App\Models\Setting::put('ai.gemini.price_input', (float) ($known['in'] ?? config('ai.gemini.price_input')));
        \App\Models\Setting::put('ai.gemini.price_output', (float) ($known['out'] ?? config('ai.gemini.price_output')));
        config(['ai.gemini.model' => $model, 'ai.gemini.price_input' => $known['in'] ?? null, 'ai.gemini.price_output' => $known['out'] ?? null]);
        \Illuminate\Support\Facades\Log::warning("Gemini: switched to {$model} (previous model is not available for this key)");
    }

    public function enabled(): bool
    {
        return (string) config('ai.gemini.key') !== '';
    }

    /**
     * @param  Property|Project  $m
     * @return array{ok: bool, texts?: array<string,string>, error?: string, input_tokens?: int, output_tokens?: int}
     */
    public function rewrite(Model $m, bool $save = true): array
    {
        $model = config('ai.gemini.model');
        $locales = array_values(array_intersect(array_keys(self::LANGUAGE_NAMES), (array) ($m->country?->locales ?? ['en'])));
        $locales = $locales ?: ['en'];

        try {
            if (! $this->enabled()) {
                throw new RuntimeException('GEMINI_API_KEY is not set in .env');
            }
            $source = $m->sourceDescription();
            if ($source === '') {
                throw new RuntimeException('No original description to rewrite');
            }

            $payload = $this->payload($m, $source, $locales);
            $response = $this->call($model, $payload);

            // Model retired / closed to this key (HTTP 404) → try the next cheapest known model and remember it.
            if ($response->status() === 404) {
                foreach (array_keys(config('ai.models', [])) as $next) {
                    if ($next === $model || in_array($next, $this->dead, true)) {
                        continue;
                    }
                    $this->dead[] = $model;
                    $try = $this->call($next, $payload);
                    if ($try->status() === 404) {
                        $model = $next;
                        continue;
                    }
                    if ($try->successful()) {
                        $this->switchModel($next);
                        $model = $next;
                    }
                    $response = $try;
                    break;
                }
            }

            if (! $response->successful()) {
                $hint = $response->status() === 429 ? (self::isDailyQuota($response) ? ' [daily quota]' : ' [rate limit]') : '';
                throw new RuntimeException('Gemini HTTP ' . $response->status() . $hint . ': ' . mb_substr((string) ($response->json('error.message') ?? $response->body()), 0, 300));
            }

            $usage = [(int) $response->json('usageMetadata.promptTokenCount', 0), (int) $response->json('usageMetadata.candidatesTokenCount', 0)];
            $raw = (string) collect($response->json('candidates.0.content.parts', []))->pluck('text')->implode('');
            $json = json_decode(preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($raw)), true);
            if (! is_array($json)) {
                $reason = $response->json('candidates.0.finishReason') ?? $response->json('promptFeedback.blockReason') ?? 'not JSON';
                throw new RuntimeException("Unexpected answer ({$reason}): " . mb_substr($raw, 0, 200));
            }

            $texts = [];
            foreach ($locales as $l) {
                $html = $this->clean((string) ($json[$l] ?? ''));
                if (mb_strlen(strip_tags($html)) >= 40) {
                    $texts[$l] = $html;
                }
            }
            if (! $texts) {
                throw new RuntimeException('Empty texts in the answer');
            }

            if ($save) {
                $m->forceFill([
                    'description_ai' => $texts,
                    'ai_source_hash' => $m->sourceHash(),
                    'ai_rewritten_at' => now(),
                ])->saveQuietly();
            }
            $this->log($m, $model, 'ok', $usage);

            return ['ok' => true, 'texts' => $texts, 'input_tokens' => $usage[0], 'output_tokens' => $usage[1]];
        } catch (\Throwable $e) {
            $this->log($m, $model, 'error', [0, 0], $e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function payload(Model $m, string $source, array $locales): array
    {
        $isProject = $m instanceof Project;
        $facts = array_filter([
            'Kind' => $isProject ? 'new-build project (residential complex)' : 'property for sale in a new-build',
            'Name' => $isProject ? $m->tr('name', 'en') : $m->tr('title', 'en'),
            'Type' => $m->type?->tr('name', 'en'),
            'Location' => implode(', ', array_filter([$m->city?->tr('name', 'en'), $m->country?->tr('name', 'en')])),
            'Bedrooms' => $isProject ? trim(($m->bedrooms_min ?? '') . ($m->bedrooms_max && $m->bedrooms_max != $m->bedrooms_min ? '–' . $m->bedrooms_max : '')) : $m->bedrooms,
            'Covered area' => ! $isProject && $m->area_covered ? $m->area_covered . ' m²' : null,
            'Units' => $isProject ? $m->units_total : null,
            'Completion' => $m->completion_date?->format('m/Y'),
        ], fn ($v) => $v !== null && $v !== '');

        $languages = implode(', ', array_map(fn ($l) => "{$l} = " . self::LANGUAGE_NAMES[$l], $locales));
        $source = mb_substr(trim(preg_replace("/\n{3,}/", "\n\n", strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</li>'], "\n", $source)))), 0, 6000);

        $brand = config('app.brand');
        $system = <<<TXT
You are a real-estate copywriter for {$brand}, a catalogue of new-build properties.
Rewrite the developer's description below into an ORIGINAL text for our website, in each requested language.

Rules:
- Keep every fact exactly: numbers, sizes, distances, materials, amenities, dates. Never invent facts, prices, yields, guarantees, legal or tax claims.
- Leave out: contact details, phone numbers, e-mails, links, calls to contact the developer or an agency, prices of individual units, the developer's self-promotion and slogans.
- Neutral, informative, friendly tone; no clichés like "dream home", no exclamation marks, no emojis.
- 2–4 short paragraphs, optionally one bullet list of key features. 80–220 words per language.
- Only these HTML tags: <p>, <ul>, <li>, <strong>. No headings, no markdown.
- Write each language natively (not a word-for-word translation), with the usual local real-estate terms.
  Ukrainian must be real Ukrainian, not Russian. Hebrew in Hebrew script. Keep proper names (project, district) as they are.
- Answer with a JSON object only: one key per language code.
TXT;

        $user = "Languages: {$languages}\n\nKnown data:\n"
            . collect($facts)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n")
            . "\n\nOriginal description:\n<<<\n{$source}\n>>>";

        return [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
            'generationConfig' => [
                'temperature' => config('ai.gemini.temperature', 0.7),
                'maxOutputTokens' => 1200 * count($locales),
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => collect($locales)->mapWithKeys(fn ($l) => [$l => ['type' => 'STRING']])->all(),
                    'required' => $locales,
                ],
            ],
        ];
    }

    /** Only safe tags; plain text paragraphs become <p>. */
    private function clean(string $html): string
    {
        $html = trim($html);
        if ($html !== '' && ! preg_match('/<(p|ul|li)\b/i', $html)) {
            $html = collect(preg_split("/\n\s*\n/", $html))->map(fn ($p) => '<p>' . e(trim($p)) . '</p>')->implode("\n");
        }
        $html = strip_tags($html, '<p><ul><li><strong><b><em><br>');

        return trim(HtmlSanitizer::clean($html));
    }

    private function log(Model $m, string $model, string $status, array $usage, ?string $error = null): void
    {
        if (! $m->exists) {
            return;
        }
        AiRewrite::create([
            'subject_type' => $m->getMorphClass(), 'subject_id' => $m->getKey(), 'model' => $model, 'status' => $status,
            'input_tokens' => $usage[0], 'output_tokens' => $usage[1], 'error' => $error ? mb_substr($error, 0, 1000) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Listings to (re)write: new or changed originals; published only.
     * $developerId — only this developer/agency; $force — also ones already rewritten (never locked ones).
     */
    public function candidates(string $type = 'all', ?int $limit = null, ?int $developerId = null, bool $force = false): \Illuminate\Support\Collection
    {
        $limit ??= config('ai.batch', 50);
        $out = collect();
        foreach (['project' => Project::class, 'property' => Property::class] as $key => $class) {
            if (! in_array($type, ['all', $key], true) || $out->count() >= $limit) {
                continue;
            }
            $class::query()
                ->when(config('ai.only_published'), fn ($q) => $q->where('status', 'published'))
                ->when($developerId, fn ($q) => $q->where('developer_id', $developerId))
                ->where('ai_locked', false)->whereNotNull('description')
                ->with(array_merge(['country', 'city', 'type'], $key === 'property' ? ['project'] : []))
                ->orderBy('id')
                ->chunk(200, function ($chunk) use (&$out, $limit, $force) {
                    foreach ($chunk as $m) {
                        if ($force ? $m->canRewrite() : $m->needsRewrite()) {
                            $out->push($m);
                        }
                        if ($out->count() >= $limit) {
                            return false;
                        }
                    }
                });
        }

        return $out->take($limit);
    }

    /**
     * Put listings on the queue in jobs of 5 (≈30–60 s each with throttling; queue retry_after is 900 s; the cron's queue worker runs them; a web request can't run for an hour).
     * @return int number of listings queued
     */
    public function queue(\Illuminate\Support\Collection $items): int
    {
        foreach ($items->chunk(5) as $chunk) {
            \App\Jobs\RewriteListings::dispatch($chunk->map(fn ($m) => $m->getMorphClass() . ':' . $m->id)->values()->all());
        }

        return $items->count();
    }
}
