<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeletedListing;
use App\Models\NotFoundLog;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class RedirectController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'manual');
        $q = trim((string) $request->get('q'));
        $data = ['tab' => $tab, 'q' => $q, 'counts' => [
            'manual' => Redirect::count(),
            'auto' => DeletedListing::count(),
            '404' => NotFoundLog::where('is_ignored', false)->count(),
        ]];

        if ($tab === 'auto') {
            // URLs built for the default market/locale of each listing
            $data['deleted'] = DeletedListing::when($q, fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('listing_id', (int) $q))
                ->latest('id')->paginate(50)->withQueryString();
            $countries = \App\Models\Country::all()->keyBy('id');
            $data['deletedUrls'] = $data['deleted']->getCollection()->mapWithKeys(function (DeletedListing $d) use ($countries) {
                $c = $countries[$d->country_id] ?? $countries->first();
                URL::defaults(['country' => $c->code, 'locale' => $c->default_locale]);

                return [$d->id => ["/{$c->code}/{$c->default_locale}/{$d->type}/{$d->listing_id}-…", $d->redirectUrl()]];
            });
        } elseif ($tab === '404') {
            $data['logs'] = NotFoundLog::where('is_ignored', $request->boolean('ignored'))
                ->when($q, fn ($w) => $w->where('path', 'like', "%{$q}%"))
                ->orderByDesc('hits')->orderByDesc('last_seen_at')->paginate(100)->withQueryString();
        } else {
            $data['redirects'] = Redirect::when($q, fn ($w) => $w->where('from_path', 'like', "%{$q}%")->orWhere('to_url', 'like', "%{$q}%"))
                ->orderByDesc('id')->paginate(100)->withQueryString();
        }

        if ($test = $request->get('test')) {
            $match = Redirect::resolve($test);
            $data['testResult'] = $match ? ['rule' => Redirect::find($match[0]['id']), 'to' => $match[1]] : false;
        }

        return view('admin.redirects.index', $data);
    }

    public function create(Request $request)
    {
        return view('admin.redirects.form', ['redirect' => new Redirect([
            'from_path' => $request->get('from', ''), 'status' => 301, 'match_type' => 'exact', 'is_active' => true,
        ])]);
    }

    public function edit(Redirect $redirect)
    {
        return view('admin.redirects.form', compact('redirect'));
    }

    public function store(Request $request)
    {
        $r = new Redirect;
        $this->save($request, $r);

        return redirect()->route('admin.redirects.index')->with('ok', "Redirect saved: {$r->from_path} → {$r->to_url}");
    }

    public function update(Request $request, Redirect $redirect)
    {
        $this->save($request, $redirect);

        return redirect()->route('admin.redirects.index')->with('ok', 'Saved');
    }

    public function destroy(Redirect $redirect)
    {
        $redirect->delete();

        return back()->with('ok', 'Deleted');
    }

    private function save(Request $request, Redirect $r): void
    {
        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:1000', function ($attr, $v, $fail) use ($request) {
                if ($request->input('match_type') === 'regex') {
                    if (@preg_match($v, '') === false) {
                        $fail('Invalid regular expression. Example: #^/old/(\d+)$#');
                    }
                } elseif (preg_match('#^/(admin|login)(/|$)#i', Redirect::normalize(rtrim($v, '*')))) {
                    $fail('Admin URLs cannot be redirected.');
                }
            }],
            'to_url' => ['required', 'string', 'max:1000', 'regex:#^(/|https?://)#'],
            'match_type' => 'required|in:exact,prefix,regex',
            'status' => 'required|in:301,302,307,308',
            'note' => 'nullable|string|max:255',
        ], ['to_url.regex' => 'Target must start with "/" or "http(s)://".']);

        $r->fill($data + [
            'preserve_query' => $request->boolean('preserve_query'),
            'is_active' => $request->boolean('is_active'),
        ])->save();

        if ($r->match_type === 'exact') {
            NotFoundLog::where('path_hash', sha1($r->from_path))->orWhere('path', $r->from_path)->delete();
        }
    }

    /** One rule per line: "/old-path  /new-path  [301]" (space, tab, comma or semicolon separated). */
    public function import(Request $request)
    {
        $request->validate(['lines' => 'required|string']);
        $ok = 0;
        $errors = [];
        foreach (preg_split('/\R/', $request->input('lines')) as $i => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/[\s,;]+/', $line);
            [$from, $to, $code] = array_pad($parts, 3, null);
            if (! $from || ! $to || ! preg_match('#^(/|https?://)#', $to)) {
                $errors[] = 'line ' . ($i + 1) . ": {$line}";
                continue;
            }
            $type = str_ends_with($from, '*') ? 'prefix' : 'exact';
            $norm = $type === 'exact' ? Redirect::normalize($from) : $from;
            Redirect::updateOrCreate(
                ['from_hash' => sha1($type === 'exact' ? mb_strtolower($norm) : Redirect::normalize($from)), 'match_type' => $type],
                ['from_path' => $from, 'to_url' => $to, 'status' => in_array((int) $code, [301, 302, 307, 308]) ? (int) $code : 301, 'is_active' => true],
            );
            if ($type === 'exact') {
                NotFoundLog::where('path', $norm)->delete();
            }
            $ok++;
        }

        return back()->with('ok', "{$ok} redirect(s) imported" . ($errors ? '. Skipped: ' . implode('; ', array_slice($errors, 0, 5)) : ''));
    }

    public function export()
    {
        $csv = "from,to,status,type,hits\n";
        foreach (Redirect::orderBy('id')->get() as $r) {
            $csv .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', [$r->from_path, $r->to_url, $r->status, $r->match_type, $r->hits])) . "\n";
        }

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="redirects-' . date('Y-m-d') . '.csv"']);
    }

    public function ignore(NotFoundLog $log)
    {
        $log->update(['is_ignored' => ! $log->is_ignored]);

        return back();
    }

    public function clear404(Request $request)
    {
        $n = NotFoundLog::where('is_ignored', $request->boolean('ignored'))->delete();

        return back()->with('ok', "{$n} entries removed from the 404 log");
    }
}
