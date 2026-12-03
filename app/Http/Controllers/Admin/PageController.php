<?php

namespace App\Http\Controllers\Admin;

use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PageController extends CrudController
{
    protected string $model = Page::class;
    protected string $route = 'pages';
    protected string $title = 'Pages';

    protected function columns(): array
    {
        return ['id' => 'ID', 'locale' => 'Lang', 'slug' => 'Slug', 'title' => 'Title'];
    }

    protected function fields(?Model $record): array
    {
        return [
            ['name' => 'locale', 'type' => 'select', 'options' => ['en' => 'en', 'uk' => 'uk', 'ru' => 'ru'], 'rules' => 'required'],
            ['name' => 'slug', 'help' => 'URL: /{lang}/articles/{slug}'],
            ['name' => 'title', 'rules' => 'required'],
            ['name' => 'body', 'type' => 'textarea', 'label' => 'Body (HTML)', 'rules' => 'required', 'rows' => 20],
            ['name' => 'meta_description'],
            ['name' => 'is_published', 'type' => 'checkbox', 'label' => 'Published'],
        ];
    }

    protected function beforeSave(Request $request, Model $record): void
    {
        $this->slugFrom($record, 'title');
    }
}
