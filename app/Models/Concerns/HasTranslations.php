<?php

namespace App\Models\Concerns;

/**
 * JSON-column translations: {"en":"...","uk":"...","ru":"..."}.
 * Declare `protected array $translatable = ['name', ...]` on the model.
 */
trait HasTranslations
{
    public function tr(string $attribute, ?string $locale = null): ?string
    {
        $values = $this->getAttribute($attribute);
        if (! is_array($values)) {
            return $values === null ? null : (string) $values;
        }
        $locale ??= app()->getLocale();
        foreach ([$locale, config('app.fallback_locale'), 'en', 'ru', 'uk'] as $l) {
            if (! empty($values[$l])) {
                return $values[$l];
            }
        }
        $first = array_values(array_filter($values));

        return $first[0] ?? null;
    }

    public function setTranslation(string $attribute, string $locale, ?string $value): static
    {
        $values = $this->getAttribute($attribute) ?? [];
        $values[$locale] = $value;
        $this->setAttribute($attribute, $values);

        return $this;
    }

    protected function initializeHasTranslations(): void
    {
        foreach ($this->translatable ?? [] as $attr) {
            $this->mergeCasts([$attr => 'array']);
        }
    }
}
