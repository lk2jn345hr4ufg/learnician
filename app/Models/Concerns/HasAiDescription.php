<?php

namespace App\Models\Concerns;

use App\Models\AiRewrite;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * description      — original text from the developer (scraper keeps it up to date)
 * description_ai   — our rewritten text per language; shown on the site when present
 */
trait HasAiDescription
{
    public function initializeHasAiDescription(): void
    {
        $this->mergeCasts(['description_ai' => 'array', 'ai_rewritten_at' => 'datetime', 'ai_locked' => 'boolean']);
    }

    public function aiRewrites(): MorphMany
    {
        return $this->morphMany(AiRewrite::class, 'subject');
    }

    /** Public page of the listing in a language of its market (null if not published). */
    public function publicUrl(?string $locale = null): ?string
    {
        $country = $this->country;
        if ($this->status !== 'published' || ! $country) {
            return null;
        }
        $locale = in_array($locale, (array) $country->locales, true) ? $locale : $country->default_locale;

        return url("{$country->code}/{$locale}/" . $this->getMorphClass() . '/' . $this->routeSlug());
    }

    /** Description for the page: rewritten text in this language → original. */
    public function descriptionHtml(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $ai = $this->description_ai[$locale] ?? null;

        return is_string($ai) && trim($ai) !== '' ? $ai : $this->tr('description', $locale);
    }

    /** The original the AI works from: the first language that has text. */
    public function sourceDescription(): string
    {
        $all = (array) ($this->description ?? []);
        foreach (['en', 'ru', 'uk', 'he'] as $l) {
            if (! empty($all[$l]) && trim(strip_tags($all[$l])) !== '') {
                return trim($all[$l]);
            }
        }

        return trim((string) (collect($all)->first(fn ($v) => is_string($v) && trim(strip_tags($v)) !== '') ?? ''));
    }

    public function sourceHash(): string
    {
        return sha1(preg_replace('/\s+/u', ' ', trim(strip_tags($this->sourceDescription()))));
    }

    /** Has an original long enough and isn't hand-edited (locked). */
    public function canRewrite(): bool
    {
        return ! $this->ai_locked && mb_strlen(strip_tags($this->sourceDescription())) >= config('ai.min_chars', 80);
    }

    /** New or changed original, long enough, not hand-edited. */
    public function needsRewrite(): bool
    {
        return $this->canRewrite() && $this->ai_source_hash !== $this->sourceHash();
    }
}
