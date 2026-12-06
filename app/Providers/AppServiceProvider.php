<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'property' => \App\Models\Property::class,
            'project' => \App\Models\Project::class,
            'user' => \App\Models\User::class,
        ]);
        Paginator::defaultView('partials.pagination');

        // Settings saved in the admin (AI key, model …) override .env.
        \App\Models\Setting::applyToConfig();

        // APP_URL=https://… → always generate https links (no mixed content behind Cloudflare).
        if (str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
    }
}
