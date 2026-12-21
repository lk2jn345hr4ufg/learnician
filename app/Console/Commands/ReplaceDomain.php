<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** After the domain move: absolute links to the old domain inside content become relative (/cyprus/en/…). */
class ReplaceDomain extends Command
{
    protected $signature = 'content:replace-domain {--from=learnician.com : old domain} {--dry-run}';

    protected $description = 'Turn https://learnician.com/… links in posts, pages, descriptions, redirects and meta templates into relative links';

    /** table => columns that can hold HTML/URLs */
    private const COLUMNS = [
        'posts' => ['body', 'excerpt', 'cover', 'meta_description'],
        'pages' => ['body'],
        'properties' => ['description', 'description_ai'],
        'projects' => ['description', 'description_ai'],
        'redirects' => ['to_url'],
        'meta_templates' => ['title', 'description'],
    ];

    public function handle(): int
    {
        $from = preg_quote(trim($this->option('from')), '#');
        // JSON columns store "/" as "\/", so match both forms
        $pattern = '#https?:(?:\\\\?/){2}(?:www\.|new\.)?' . $from . '(?=[\\\\/"\'\s<?\#]|$)#i';
        $total = 0;

        foreach (self::COLUMNS as $table => $columns) {
            if (! \Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter($columns, fn ($c) => \Schema::hasColumn($table, $c)));
            foreach (DB::table($table)->select(array_merge(['id'], $columns))->orderBy('id')->cursor() as $row) {
                $changes = [];
                foreach ($columns as $c) {
                    $v = $row->{$c};
                    if (is_string($v) && preg_match($pattern, $v)) {
                        $new = preg_replace($pattern, '', $v);
                        $new = preg_replace('#(href|src)=(["\'])(?=["\'])#i', '$1=$2/', $new);   // bare domain link → "/"
                        $changes[$c] = $new;
                    }
                }
                if ($changes) {
                    $total++;
                    $this->line("{$table}#{$row->id}: " . implode(', ', array_keys($changes)));
                    if (! $this->option('dry-run')) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            }
        }
        $this->info(($this->option('dry-run') ? 'Would change ' : 'Changed ') . $total . ' row(s).');
        \Illuminate\Support\Facades\Cache::flush();

        return self::SUCCESS;
    }
}
