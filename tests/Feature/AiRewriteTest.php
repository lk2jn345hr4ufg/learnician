<?php

namespace Tests\Feature;

use App\Models\AiRewrite;
use App\Models\Project;
use App\Models\Property;
use App\Models\User;
use App\Support\DescriptionRewriter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiRewriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->seed(DemoSeeder::class);
        config(['ai.gemini.key' => 'test-key']);
        $this->waits = [];
        DescriptionRewriter::$sleeper = function ($s) { $this->waits[] = $s; };   // no real sleeping in tests
        \Illuminate\Support\Facades\Cache::forget('gemini.next_at');
    }

    private array $waits = [];

    private function fakeGemini(?callable $inspect = null): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) use ($inspect) {
            $inspect && $inspect($request);
            $langs = $request['generationConfig']['responseSchema']['required'];
            $texts = collect($langs)->mapWithKeys(fn ($l) => [$l => "<p>Rewritten {$l} text about this listing, with sea views and a private pool.</p><script>x</script><ul><li>Pool</li></ul>"])->all();

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($texts)]]], 'finishReason' => 'STOP']],
                'usageMetadata' => ['promptTokenCount' => 700, 'candidatesTokenCount' => 900],
            ]);
        }]);
    }

    public function test_rewrites_into_every_market_language_and_shows_it(): void
    {
        $project = Project::first();
        $project->update(['description' => ['en' => '<p>' . str_repeat('A lovely complex near the beach with pools and gardens. ', 4) . 'Call +357 99 123456!</p>']]);

        $sent = null;
        $this->fakeGemini(function ($r) use (&$sent) { $sent = $r; });
        $res = app(DescriptionRewriter::class)->rewrite($project);

        $this->assertTrue($res['ok'], $res['error'] ?? '');
        $this->assertSame(['en', 'uk', 'ru', 'he'], array_keys($res['texts']));            // Cyprus market languages
        $this->assertStringContainsString('models/gemini-3.1-flash-lite:generateContent', $sent->url());
        $this->assertSame('test-key', $sent->header('x-goog-api-key')[0]);
        $this->assertStringContainsString('A lovely complex near the beach', $sent['contents'][0]['parts'][0]['text']);
        $this->assertStringNotContainsString('<script>', $res['texts']['en']);
        $this->assertStringContainsString('<li>Pool</li>', $res['texts']['en']);

        $project->refresh();
        $this->assertFalse($project->needsRewrite());
        $this->assertSame(1, AiRewrite::where('status', 'ok')->count());
        $this->assertEqualsWithDelta((700 * 0.25 + 900 * 1.50) / 1e6, AiRewrite::first()->cost(), 1e-9);

        // the site shows the rewrite; units of the project inherit it without their own call
        $this->get("/cyprus/uk/project/{$project->routeSlug()}")->assertSee('Rewritten uk text');
        $unit = $project->properties()->first();
        $unit->update(['description' => $project->description, 'status' => 'published']);
        $this->assertFalse($unit->fresh()->needsRewrite());
        $this->get("/cyprus/ru/property/{$unit->routeSlug()}")->assertSee('Rewritten ru text');

        // original changes → needs a new rewrite; a locked one never does
        $project->update(['description' => ['en' => '<p>' . str_repeat('Completely new text from the developer. ', 5) . '</p>']]);
        $this->assertTrue($project->fresh()->needsRewrite());
        $project->update(['ai_locked' => true]);
        $this->assertFalse($project->fresh()->needsRewrite());
    }

    public function test_command_and_errors(): void
    {
        Project::query()->update(['description' => ['en' => str_repeat('Spacious apartments with sea views and a gym. ', 4)]]);
        Property::query()->update(['description' => null]);
        $this->fakeGemini();

        $this->artisan('descriptions:rewrite --dry-run')->expectsOutputToContain('listing(s) to rewrite')->assertSuccessful();
        $this->assertSame(0, AiRewrite::count());
        $this->artisan('descriptions:rewrite')->expectsOutputToContain('ok, 0 failed')->assertSuccessful();
        $this->assertSame(0, app(DescriptionRewriter::class)->candidates()->count());

        // API error is logged, nothing saved
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);
        $p = Project::first();
        $p->update(['description' => ['en' => str_repeat('Another original description of the project. ', 4)]]);
        $r = app(DescriptionRewriter::class)->rewrite($p);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('API key not valid', $r['error']);
        $this->assertTrue($p->fresh()->needsRewrite());
    }

    public function test_admin_page(): void
    {
        $this->fakeGemini();
        $project = Project::first();
        $project->update(['description' => ['en' => str_repeat('Townhouses with gardens close to schools. ', 4)]]);
        $this->actingAs(User::where('is_admin', true)->first());

        $this->get('/admin/ai')->assertOk()->assertSee('AI descriptions')->assertSee('gemini-3.1-flash-lite');
        $this->post('/admin/ai/one', ['ref' => "https://learnician.com/cyprus/en/project/{$project->routeSlug()}"])->assertRedirect();
        $this->get('/admin/ai')->assertSee('Rewritten en text')->assertSee('ok')
            ->assertSee('href="' . url("cyprus/uk/project/{$project->routeSlug()}") . '"', false)       // log: page on the site per language
            ->assertSee('href="' . url("cyprus/he/project/{$project->routeSlug()}") . '"', false);
        $this->get("/admin/projects/{$project->id}/edit")->assertOk()->assertSee('AI description');
    }

    public function test_settings_from_admin(): void
    {
        config(['ai.gemini.key' => null]);
        $this->actingAs(User::where('is_admin', true)->first());
        $this->get('/admin/ai')->assertOk()->assertSee('no API key');

        $this->post('/admin/ai/settings', ['key' => 'AIzaSECRET1234', 'model' => 'gemini-3.1-flash-lite', 'temperature' => 0.5, 'batch' => 20, 'auto' => 1])
            ->assertRedirect('/admin/ai');
        $raw = \App\Models\Setting::find('ai.gemini.key')->value;
        $this->assertStringNotContainsString('AIzaSECRET1234', $raw);                 // encrypted at rest

        // what the app sees on the next request
        \App\Models\Setting::applyToConfig();
        $this->assertSame('AIzaSECRET1234', config('ai.gemini.key'));
        $this->assertSame('gemini-3.1-flash-lite', config('ai.gemini.model'));
        $this->assertSame(0.25, (float) config('ai.gemini.price_input'));
        $this->assertTrue(config('ai.auto'));
        $this->assertSame(20, config('ai.batch'));
        $this->get('/admin/ai')->assertSee('connected')->assertSee('value="AIzaSECRET1234"', false);   // shown in the admin as is

        // unchanged key field keeps the key; a custom model with its own prices
        $this->post('/admin/ai/settings', ['key' => 'AIzaSECRET1234', 'model' => '_custom', 'custom_model' => 'gemini-9-ultra-lite', 'price_input' => 0.05, 'price_output' => 0.2, 'temperature' => 0.7, 'batch' => 50]);
        \App\Models\Setting::applyToConfig();
        $this->assertSame('AIzaSECRET1234', config('ai.gemini.key'));
        $this->assertSame('gemini-9-ultra-lite', config('ai.gemini.model'));
        $this->assertFalse(config('ai.auto'));

        // check key → list of models
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['models' => [
            ['name' => 'models/gemini-2.5-flash-lite', 'supportedGenerationMethods' => ['generateContent']],
            ['name' => 'models/text-embedding-004', 'supportedGenerationMethods' => ['embedContent']],
        ]])]);
        $this->post('/admin/ai/check')->assertRedirect()->assertSessionHas('available_models', ['gemini-2.5-flash-lite']);

        $this->post('/admin/ai/settings', ['key' => '', 'model' => 'gemini-2.5-flash-lite', 'temperature' => 0.7, 'batch' => 50]);
        $this->assertNull(\App\Models\Setting::find('ai.gemini.key'));
    }

    public function test_falls_back_when_google_retires_the_model(): void
    {
        \App\Models\Setting::put('ai.gemini.model', 'gemini-2.5-flash-lite');
        \App\Models\Setting::applyToConfig();
        $project = Project::first();
        $project->update(['description' => ['en' => str_repeat('Villas with private pools close to the sea. ', 4)]]);

        $calls = [];
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) use (&$calls) {
            preg_match('#models/([^:]+):#', $request->url(), $m);
            $calls[] = $m[1];
            if (in_array($m[1], ['gemini-2.5-flash-lite', 'gemini-3.1-flash-lite'], true)) {
                return Http::response(['error' => ['code' => 404, 'message' => "This model models/{$m[1]} is no longer available to new users."]], 404);
            }
            $langs = $request['generationConfig']['responseSchema']['required'];

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(array_fill_keys($langs, '<p>Fallback text about villas with private pools near the sea.</p>'))]]]]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10]]);
        }]);

        $r = app(DescriptionRewriter::class)->rewrite($project);
        $this->assertTrue($r['ok'], $r['error'] ?? '');
        $this->assertSame(['gemini-2.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-3.5-flash-lite'], $calls);
        $this->assertSame('gemini-3.5-flash-lite', \App\Models\Setting::get('ai.gemini.model'));   // remembered
        $this->assertSame(0.30, (float) \App\Models\Setting::get('ai.gemini.price_input'));
    }

    public function test_rewrite_all_listings_of_one_developer(): void
    {
        $this->fakeGemini();
        \Illuminate\Support\Facades\Queue::fake();
        $dev = \App\Models\Developer::where('slug', '477-property-gallery')->first();
        $other = \App\Models\Developer::where('slug', '745-olias-homes')->first();
        Property::query()->update(['description' => ['en' => str_repeat('Bright apartment with a large veranda and sea views. ', 3)]]);
        Project::query()->update(['description' => null]);
        Property::query()->limit(2)->update(['developer_id' => $other->id]);
        $mine = Property::where('developer_id', $dev->id)->where('status', 'published')->count();
        $this->assertGreaterThan(1, $mine);

        $this->actingAs(User::where('is_admin', true)->first());
        $this->get('/admin/ai')->assertSee('Property Gallery — 0 / ' . $mine . ' rewritten');
        $this->post('/admin/ai/run', ['developer_id' => $dev->id, 'type' => 'all'])->assertRedirect()->assertSessionHas('ok');

        $jobs = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\RewriteListings::class);
        $this->assertCount((int) ceil($mine / 5), $jobs);
        $refs = $jobs->flatMap(fn ($j) => $j->refs);
        $this->assertCount($mine, $refs);
        $this->assertTrue($refs->every(fn ($r) => Property::find(explode(':', $r)[1])->developer_id === $dev->id));

        // run the jobs → everything rewritten; again without "force" → nothing left, with "force" → all again
        $jobs->each(fn ($j) => $j->handle(app(DescriptionRewriter::class)));
        $this->assertSame(0, app(DescriptionRewriter::class)->candidates('all', 1000, $dev->id)->count());
        $this->assertSame($mine, app(DescriptionRewriter::class)->candidates('all', 1000, $dev->id, true)->count());
        Property::where('developer_id', $dev->id)->limit(1)->update(['ai_locked' => true]);
        $this->assertSame($mine - 1, app(DescriptionRewriter::class)->candidates('all', 1000, $dev->id, true)->count());

        $this->artisan('descriptions:rewrite --developer=477-property-gallery --force --dry-run')
            ->expectsOutputToContain(($mine - 1) . ' listing(s) to rewrite')->assertSuccessful();
    }

    public function test_queue_status_on_admin_page(): void
    {
        $this->actingAs(User::where('is_admin', true)->first());
        $this->get('/admin/ai')->assertOk()->assertDontSee('listings waiting');

        $q = app('queue')->connection('database');
        $q->push(new \App\Jobs\RewriteListings(['project:1', 'property:2', 'property:3']));
        $q->push(new \App\Jobs\RewriteListings(['property:4']));
        $this->get('/admin/ai')->assertSee('listings waiting')->assertSee('4')->assertSee('2 jobs')->assertDontSee('cron isn');

        // jobs older than 3 minutes and nothing processed → warning
        \Illuminate\Support\Facades\DB::table('jobs')->update(['created_at' => now()->subMinutes(10)->timestamp]);
        $this->get('/admin/ai')->assertSee('the cron isn', false)->assertSee('Process now');
    }

    public function test_stop_the_rewrite_queue(): void
    {
        $sent = 0;
        $this->fakeGemini(function () use (&$sent) { $sent++; });
        $this->actingAs(User::where('is_admin', true)->first());
        $q = app('queue')->connection('database');
        $q->push(new \App\Jobs\RewriteListings(['project:1', 'property:2']));
        $running = new \App\Jobs\RewriteListings(['project:1']);            // imagine this one is being worked on

        $this->get('/admin/ai')->assertSee('■ Stop', false);
        $this->post('/admin/ai/stop')->assertRedirect()->assertSessionHas('ok');
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('jobs')->count());

        $running->handle(app(DescriptionRewriter::class));                    // queued before "Stop" → does nothing
        $this->assertSame(0, $sent);

        $this->travel(2)->seconds();
        $later = new \App\Jobs\RewriteListings(['project:1']);              // queued after → works normally
        Project::find(1)->update(['description' => ['en' => str_repeat('A new text about the project and its gardens. ', 3)]]);
        $later->handle(app(DescriptionRewriter::class));
        $this->assertSame(1, $sent);
    }

    public function test_rate_limits_are_retried_and_requests_spaced(): void
    {
        $project = Project::first();
        $project->update(['description' => ['en' => str_repeat('Modern villas with gardens close to the beach. ', 3)]]);
        $ok = fn ($request) => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(array_fill_keys($request['generationConfig']['responseSchema']['required'], '<p>Text written after the rate limit has passed, about modern villas.</p>'))]]]]]]);
        $n = 0;
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) use (&$n, $ok) {
            $n++;
            if ($n === 1) {
                return Http::response(['error' => ['code' => 429, 'message' => 'Resource exhausted', 'details' => [['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '7s']]]], 429);
            }
            if ($n === 2) {
                return Http::response(['error' => ['code' => 429, 'message' => 'Too many requests']], 429);
            }

            return $ok($request);
        }]);
        config(['ai.gemini.rpm' => 30]);

        $r = app(DescriptionRewriter::class)->rewrite($project);
        $this->assertTrue($r['ok'], $r['error'] ?? '');
        $this->assertSame(3, $n);
        $this->assertContains(8.0, $this->waits);          // Google's "retry in 7s" (+1)
        $this->assertContains(20.0, $this->waits);           // then exponential backoff
        // requests are spaced 60/30 = 2 s apart
        $this->assertNotEmpty(array_filter($this->waits, fn ($w) => $w > 1.5 && $w <= 2.0));
    }

    public function test_daily_quota_and_persistent_429_go_back_to_the_queue(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Project::query()->update(['description' => ['en' => str_repeat('Apartments in a quiet area with a pool. ', 3)]]);
        $calls = 0;
        Http::fake(['generativelanguage.googleapis.com/*' => function () use (&$calls) {
            $calls++;

            return Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded for metric: generate_content_free_tier_requests, limit: 0, GenerateRequestsPerDayPerProjectPerModel']], 429);
        }]);

        $ids = Project::limit(2)->pluck('id')->map(fn ($id) => "project:$id")->all();
        (new \App\Jobs\RewriteListings($ids))->handle(app(DescriptionRewriter::class));

        $this->assertSame(1, $calls);                                      // daily quota: no pointless retries
        $this->assertStringContainsString('[daily quota]', AiRewrite::latest('id')->value('error'));
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RewriteListings::class, fn ($job) => $job->refs === $ids && $job->delay !== null);
    }

    public function test_project_without_own_text_shows_a_units_description(): void
    {
        $project = Project::first();
        $project->update(['description' => null, 'description_ai' => null]);
        $unit = $project->properties()->first();
        $unit->update(['status' => 'published', 'sale_status' => 'available', 'description' => ['en' => '<p>Original unit text about the villa.</p>'],
            'description_ai' => ['en' => '<p>AI unit text about a villa with a pool.</p>', 'ru' => '<p>AI текст о вилле.</p>']]);

        $this->get("/cyprus/en/project/{$project->routeSlug()}")->assertOk()->assertSee('AI unit text about a villa');
        $this->get("/cyprus/ru/project/{$project->routeSlug()}")->assertSee('AI текст о вилле');
        // a project's own text still wins
        $project->update(['description' => ['en' => '<p>The project has its own text.</p>']]);
        $this->get("/cyprus/en/project/{$project->routeSlug()}")->assertSee('its own text')->assertDontSee('AI unit text');
    }
}
