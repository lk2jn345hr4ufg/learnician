<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * One address for the whole site: requests to the old domains (learnician.com …) or to www.<domain>
 * get a 301 to the same path and query on APP_URL — Google moves the rankings over page by page.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next)
    {
        $canonical = parse_url((string) config('app.url'), PHP_URL_HOST);
        $host = strtolower($request->getHost());

        if ($canonical && $host !== $canonical
            && (in_array($host, (array) config('app.legacy_hosts'), true) || $host === 'www.' . $canonical)) {
            return redirect()->away(rtrim((string) config('app.url'), '/') . $request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
