<?php

namespace App\Http\Middleware;

use App\Models\NotFoundLog;
use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global middleware (runs before routing, so it also catches URLs that have no route):
 *  1. if a redirect rule matches the path → redirect;
 *  2. if the page ends up 404 → remember it in the 404 log (Admin → Redirects → 404 log).
 */
class HandleRedirects
{
    private const SKIP = '#^/(admin|login|logout|build|storage|livewire|up$)|\.(css|js|map|png|jpe?g|gif|svg|webp|ico|woff2?|txt|xml)$#i';

    public function handle(Request $request, Closure $next): Response
    {
        $path = '/' . ltrim($request->getPathInfo(), '/');
        $skip = (bool) preg_match(self::SKIP, $path);

        if (! $skip && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            try {
                $match = Redirect::resolve($path);
            } catch (\Throwable) {
                $match = null;      // e.g. table missing before "php artisan migrate"
            }
            if ($match) {
                [$rule, $to] = $match;
                $target = str_starts_with($to, 'http') ? $to : url($to);
                $targetPath = Redirect::normalize($target);
                $sameHost = ! str_starts_with($to, 'http') || parse_url($to, PHP_URL_HOST) === $request->getHost();
                if (! ($sameHost && strcasecmp($targetPath, Redirect::normalize($path)) === 0)) {      // no self-loops
                    if ($rule['preserve_query'] && $request->getQueryString() && ! str_contains($target, '?')) {
                        $target .= '?' . $request->getQueryString();
                    }
                    Redirect::recordHit($rule['id']);

                    return redirect()->to($target, (int) $rule['status']);
                }
            }
        }

        $response = $next($request);

        if (! $skip && $response->getStatusCode() === 404 && $request->isMethod('GET')) {
            try {
                NotFoundLog::record($request->getRequestUri(), $request->headers->get('referer'));
            } catch (\Throwable) {
            }
        }

        return $response;
    }
}
