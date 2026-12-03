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
            ['name' => 'locale', 'type' => 'select', 'options' => ['en' => 'en', 'uk' => 'uk', 'ru' => 'ru'], 'rules' => 'required'],
            ['name' => 'country_id', 'type' => 'select', 'label' => 'Market', 'options' => ['' => 'All'] + Country::pluck('code', 'id')->all()],
            ['name' => 'title', 'rules' => 'required|max:190'], ['name' => 'slug'],
            ['name' => 'cover', 'label' => 'Cover image URL', 'rules' => 'nullable|url'],
            ['name' => 'excerpt', 'type' => 'textarea'],
            ['name' => 'body', 'type' => 'textarea', 'label' => 'Body (HTML)', 'rules' => 'required', 'rows' => 20],
            ['name' => 'meta_description', 'rules' => 'nullable|max:255'],
            ['name' => 'published_at', 'type' => 'date', 'label' => 'Publish date (empty = draft)'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'title');
    }
}
