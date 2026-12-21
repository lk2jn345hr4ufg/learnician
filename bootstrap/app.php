<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Manual redirects + 404 log (Admin → Redirects). Global, so it also sees URLs with no route.
        $middleware->prepend(\App\Http\Middleware\HandleRedirects::class);
        $middleware->prepend(\App\Http\Middleware\CanonicalHost::class);      // old domains → spiti.estate (runs first)
        // Behind Cloudflare / cPanel proxy: trust X-Forwarded-Proto so https:// URLs are generated.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
