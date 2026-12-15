<?php

namespace App\Http\Controllers\Admin;

use App\Models\Country;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PostController extends CrudController
{
    protected string $model = Post::class;
    protected string $route = 'posts';
    protected string $title = 'Blog posts';
    protected array $searchable = ['title', 'slug'];

    protected function columns(): array
    {
        return ['id' => 'ID', 'locale' => 'Lang', 'title' => 'Title', 'published_at' => fn (Post $p) => $p->published_at?->format('Y-m-d') ?? '<span class="muted">draft</span>'];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'locale', 'type' => 'select', 'options' => ['en' => 'en', 'uk' => 'uk', 'ru' => 'ru', 'he' => 'he'], 'rules' => 'required'],
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => ['' => 'All'] + Country::pluck('code', 'id')->all()],
            ['name' => 'title', 'rules' => 'required|max:190'], ['name' => 'slug'],
            ['name' => 'cover', 'label' => 'Cover image URL', 'rules' => 'nullable|url'],
            ['name' => 'excerpt', 'type' => 'textarea'],
            ['name' => 'body', 'type' => 'html', 'label' => 'Body', 'rules' => 'required'],
            ['name' => 'meta_description', 'rules' => 'nullable|max:255'],
            ['name' => 'published_at', 'type' => 'date', 'label' => 'Publish date (empty = draft)'],
            ...$this->translationFields($record),
        ];
    }

    /**
     * "Translation (uk)" selects: link this post with its versions in other languages.
     * Linked posts share translation_group → hreflang + the language switcher go to each other.
     * Without a translation the other languages' URL of this post 301s to that language's home page.
     */
    private function translationFields(?Model $record): array
    {
        $fields = [];
        $current = $record?->translation_group ? Post::where('translation_group', $record->translation_group)->where('id', '!=', $record->id)->get()->keyBy('locale') : collect();
        foreach (['en', 'uk', 'ru', 'he'] as $l) {
            if ($record?->locale === $l) {
                continue;
            }
            $options = ['' => '— no translation —'] + Post::where('locale', $l)->when($record?->id, fn ($q) => $q->where('id', '!=', $record->id))
                ->orderBy('title')->pluck('title', 'id')->map(fn ($t, $id) => \Illuminate\Support\Str::limit($t, 90) . " (#{$id})")->all();
            $fields[] = ['name' => "translation_{$l}", 'type' => 'select', 'label' => "Translation ({$l})", 'virtual' => true,
                'options' => $options, 'value' => $current->get($l)?->id];
        }

        return $fields;
    }

    protected function afterSave(Request $request, Model $record): void
    {
        $chosen = collect(['en', 'uk', 'ru', 'he'])->filter(fn ($l) => $l !== $record->locale)
            ->mapWithKeys(fn ($l) => [$l => (int) $request->input("translation_{$l}")])->filter();

        // leave the old group: posts no longer chosen lose the link to this one
        if ($record->translation_group) {
            Post::where('translation_group', $record->translation_group)->where('id', '!=', $record->id)
                ->whereNotIn('id', $chosen->values())->update(['translation_group' => null]);
        }
        if ($chosen->isEmpty()) {
            $record->forceFill(['translation_group' => null])->saveQuietly();

            return;
        }
        $group = $record->translation_group ?: (string) \Illuminate\Support\Str::uuid();
        $record->forceFill(['translation_group' => $group])->saveQuietly();
        foreach ($chosen as $l => $id) {
            // the chosen post may sit in another group: take it (and drop its old sibling in this language)
            Post::where('translation_group', $group)->where('locale', $l)->where('id', '!=', $id)->update(['translation_group' => null]);
            Post::whereKey($id)->where('locale', $l)->update(['translation_group' => $group]);
        }
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'title');
    }
}
