<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * One address for the whole site: requests to the old domains (learnician.com …), to www.<domain>
 * or over plain http get a 301 to the same path and query on APP_URL (https://spiti.estate)
 * — Google moves the rankings over page by page.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next)
    {
        $canonical = parse_url((string) config('app.url'), PHP_URL_HOST);
        $host = strtolower($request->getHost());

        $wrongHost = $canonical && $host !== $canonical
            && (in_array($host, (array) config('app.legacy_hosts'), true) || $host === 'www.' . $canonical);
        // http → https (behind Cloudflare the scheme comes from X-Forwarded-Proto; trustProxies is on)
        $insecure = $host === $canonical && str_starts_with((string) config('app.url'), 'https://') && ! $request->secure();

        if ($wrongHost || $insecure) {
            return redirect()->away(rtrim((string) config('app.url'), '/') . $request->getRequestUri(), 301);
        }

        // /cyprus/en/properties/ → /cyprus/en/properties (one URL per page; the query string is kept)
        $path = $request->getPathInfo();
        if ($path !== '/' && str_ends_with($path, '/') && $request->isMethodSafe()) {
            $query = $request->getQueryString();

            return redirect()->to(rtrim($request->getSchemeAndHttpHost() . $request->getBaseUrl() . rtrim($path, '/'), '/') . ($query ? '?' . $query : ''), 301);
        }

        return $next($request);
    }
}
