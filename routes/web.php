<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\SetMarket;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'root'])->name('root');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::redirect('/admin', '/admin/moderation');

// Login (admin only for now)
Route::get('/login', [AuthController::class, 'form'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::redirect('/users/sign_in', '/login', 301);
Route::redirect('/users/sign_up', '/cyprus/en/articles/contact-us', 302);
Route::redirect('/platform', '/en/articles/contact-us', 302);

// Static pages keep the old /{locale}/articles/{slug} form.
Route::get('/{locale}/articles/{slug}', [ContentController::class, 'page'])->where('locale', 'en|uk|ru|he')->name('page');

Route::prefix('{country}/{locale}')
    ->where(['country' => '[a-z]{2,16}', 'locale' => 'en|uk|ru|he'])
    ->middleware(SetMarket::class)
    ->group(function () {
        Route::get('/', [CatalogController::class, 'home'])->name('home');

        Route::get('properties', [CatalogController::class, 'index'])->name('properties');
        Route::get('properties/developers/{developer}', [DeveloperController::class, 'show'])->name('developer');
        Route::get('properties/agencies/{developer}', [DeveloperController::class, 'show'])->name('agency');
        Route::get('properties/{type}', [CatalogController::class, 'index'])->name('properties.type');
        Route::get('properties/{type}/{city}', [CatalogController::class, 'index'])->name('properties.type.city');
        Route::get('property/{property}', [CatalogController::class, 'show'])->where('property', '\d+.*')->name('property');
        Route::get('city/{city}', [CatalogController::class, 'city'])->name('city');

        Route::get('developers/{city?}', [DeveloperController::class, 'index'])->name('developers');
        Route::get('agencies/{city?}', [DeveloperController::class, 'agencies'])->name('agencies');
        Route::get('projects', [ProjectController::class, 'index'])->name('projects');
        Route::get('project/{project}', [ProjectController::class, 'show'])->where('project', '\d+.*')->name('project');

        Route::get('blog', [ContentController::class, 'blog'])->name('blog');
        Route::get('blog/{slug}', [ContentController::class, 'post'])->name('post');
        // Old business directory (EN /offline-business, RU/UK/KZ /business) is closed:
        // the hub, every category and every deeper page → 301 to this market's home page.
        Route::get('{section}/{rest?}', [ContentController::class, 'businessesGone'])
            ->where(['section' => 'business|offline-business', 'rest' => '.*'])->name('businesses');
        Route::get('articles/{slug}', [ContentController::class, 'marketPage'])->name('market.page');

        Route::post('lead', [LeadController::class, 'store'])->middleware('throttle:5,1')->name('lead');
    });

Route::prefix('admin')->name('admin.')->middleware(['auth', EnsureAdmin::class])->group(function () {
    Route::get('moderation', [Admin\ModerationController::class, 'index'])->name('moderation');
    Route::get('moderation/{item}', [Admin\ModerationController::class, 'show'])->name('moderation.show');
    Route::post('moderation/{item}/approve', [Admin\ModerationController::class, 'approve'])->name('moderation.approve');
    Route::post('moderation/{item}/reject', [Admin\ModerationController::class, 'reject'])->name('moderation.reject');
    Route::post('moderation/{item}/apply', [Admin\ModerationController::class, 'applyChanges'])->name('moderation.apply');
    Route::post('moderation/bulk', [Admin\ModerationController::class, 'bulk'])->name('moderation.bulk');

    Route::get('changes', [Admin\ModerationController::class, 'changes'])->name('changes');

    Route::resource('sources', Admin\SourceController::class)->except(['show']);
    Route::get('sources/{source}', [Admin\SourceController::class, 'show'])->name('sources.show');
    Route::post('sources/{source}/test', [Admin\SourceController::class, 'test'])->name('sources.test');
    Route::post('sources/{source}/run', [Admin\SourceController::class, 'run'])->name('sources.run');
    Route::get('runs/{run}', [Admin\SourceController::class, 'runLog'])->name('runs.show');
    Route::post('runs/{run}/stop', [Admin\SourceController::class, 'stop'])->name('runs.stop');

    Route::resource('properties', Admin\PropertyController::class)->except(['show']);
    Route::resource('projects', Admin\ProjectController::class)->except(['show']);
    Route::resource('developers', Admin\DeveloperController::class)->except(['show']);
    Route::resource('cities', Admin\CityController::class)->except(['show']);
    Route::resource('posts', Admin\PostController::class)->except(['show']);
    Route::resource('pages', Admin\PageController::class)->except(['show']);
    Route::get('redirects/export', [Admin\RedirectController::class, 'export'])->name('redirects.export');
    Route::post('redirects/import', [Admin\RedirectController::class, 'import'])->name('redirects.import');
    Route::post('redirects/404/{log}/ignore', [Admin\RedirectController::class, 'ignore'])->name('redirects.ignore');
    Route::post('redirects/404/clear', [Admin\RedirectController::class, 'clear404'])->name('redirects.clear404');
    Route::resource('redirects', Admin\RedirectController::class)->except(['show']);
    Route::get('seo/meta', [Admin\MetaTemplateController::class, 'index'])->name('meta.index');
    Route::post('uploads/image', [Admin\UploadController::class, 'image'])->name('uploads.image');
    Route::get('ai', [Admin\AiRewriteController::class, 'index'])->name('ai.index');
    Route::post('ai/run', [Admin\AiRewriteController::class, 'run'])->name('ai.run');
    Route::post('ai/one', [Admin\AiRewriteController::class, 'one'])->name('ai.one');
    Route::post('ai/settings', [Admin\AiRewriteController::class, 'settings'])->name('ai.settings');
    Route::post('ai/check', [Admin\AiRewriteController::class, 'check'])->name('ai.check');
    Route::post('ai/work', [Admin\AiRewriteController::class, 'work'])->name('ai.work');
    Route::post('ai/stop', [Admin\AiRewriteController::class, 'stop'])->name('ai.stop');
    Route::post('ai/failed', [Admin\AiRewriteController::class, 'failed'])->name('ai.failed');
    Route::post('seo/meta/{type}', [Admin\MetaTemplateController::class, 'update'])->name('meta.update');
    Route::get('leads', [Admin\LeadController::class, 'index'])->name('leads');
    Route::post('leads/{lead}/toggle', [Admin\LeadController::class, 'toggle'])->name('leads.toggle');
    Route::delete('leads/{lead}', [Admin\LeadController::class, 'destroy'])->name('leads.destroy');
    Route::post('leads/bulk-delete', [Admin\LeadController::class, 'bulkDestroy'])->name('leads.bulk-delete');
});
