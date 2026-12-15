<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Small generic CRUD for the admin. Subclasses describe fields; one form/index view renders all.
 *
 * Field types: text, textarea, number, date, select, checkbox, tr (one input per locale),
 *              tr_textarea, lines (array ⇄ one value per line), json.
 */
abstract class CrudController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;
    protected string $route;
    protected string $title;
    protected array $searchable = [];
    public const LOCALES = ['en', 'uk', 'ru', 'he'];

    abstract protected function fields(?Model $record): array;

    /** @return array<string, string|\Closure> */
    abstract protected function columns(): array;

    protected function query(Request $request): Builder
    {
        return $this->model::query()->latest('id');
    }

    public function index(Request $request)
    {
        $q = $this->query($request);
        if ($s = trim((string) $request->get('q'))) {
            $q->where(function ($w) use ($s) {
                foreach ($this->searchable as $col) {
                    $w->orWhere($col, 'like', "%{$s}%");
                }
                is_numeric($s) && $w->orWhere('id', (int) $s);
            });
        }

        return view('admin.crud.index', [
            'records' => $q->paginate(50)->withQueryString(),
            'columns' => $this->columns(), 'route' => $this->route, 'title' => $this->title,
            'searchable' => (bool) $this->searchable, 'filters' => $this->filters(),
        ]);
    }

    protected function filters(): array
    {
        return [];
    }

    public function create()
    {
        return $this->form(new $this->model);
    }

    public function edit(string $id)
    {
        return $this->form($this->model::findOrFail($id));
    }

    protected function form(Model $record)
    {
        return view('admin.crud.form', [
            'record' => $record, 'fields' => $this->fields($record),
            'route' => $this->route, 'title' => $this->title, 'locales' => self::LOCALES,
        ]);
    }

    public function store(Request $request)
    {
        $record = new $this->model;
        $this->save($request, $record);

        return redirect()->route("admin.{$this->route}.edit", $record)->with('ok', 'Saved');
    }

    public function update(Request $request, string $id)
    {
        $this->save($request, $this->model::findOrFail($id));

        return back()->with('ok', 'Saved');
    }

    public function destroy(string $id)
    {
        $this->model::findOrFail($id)->delete();

        return redirect()->route("admin.{$this->route}.index")->with('ok', 'Deleted');
    }

    protected function save(Request $request, Model $record): void
    {
        $fields = $this->fields($record);
        $rules = [];
        foreach ($fields as $f) {
            $rules[$f['name']] = $f['rules'] ?? 'nullable';
        }
        $request->validate($rules);

        foreach ($fields as $f) {
            if (! empty($f['virtual'])) {
                continue;                      // handled in afterSave()
            }
            $name = $f['name'];
            $value = $request->input($name);
            $record->{$name} = match ($f['type'] ?? 'text') {
                'checkbox' => $request->boolean($name),
                'tr', 'tr_textarea' => array_filter((array) $value, fn ($v) => $v !== null && $v !== '') ?: null,
                'lines' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $value)))) ?: null,
                'json' => $value === null || trim($value) === '' ? null : json_decode($value, true, 512, JSON_THROW_ON_ERROR),
                'select', 'number' => $value === '' ? null : $value,
                default => $value,
            };
        }
        $this->beforeSave($request, $record);
        $record->save();
        $this->afterSave($request, $record);
    }

    protected function beforeSave(Request $request, Model $record): void {}

    protected function afterSave(Request $request, Model $record): void {}

    protected function slugFrom(Model $record, string $source): void
    {
        if (! $record->slug) {
            $v = $record->{$source};
            $v = is_array($v) ? ($v['en'] ?? reset($v)) : $v;
            $record->slug = Str::slug((string) $v) ?: Str::random(8);
        }
    }
}
