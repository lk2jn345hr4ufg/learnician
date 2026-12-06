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
    }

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
        $this->assertStringContainsString('models/gemini-2.5-flash-lite:generateContent', $sent->url());
        $this->assertSame('test-key', $sent->header('x-goog-api-key')[0]);
        $this->assertStringContainsString('A lovely complex near the beach', $sent['contents'][0]['parts'][0]['text']);
        $this->assertStringNotContainsString('<script>', $res['texts']['en']);
        $this->assertStringContainsString('<li>Pool</li>', $res['texts']['en']);

        $project->refresh();
        $this->assertFalse($project->needsRewrite());
        $this->assertSame(1, AiRewrite::where('status', 'ok')->count());
        $this->assertEqualsWithDelta((700 * 0.10 + 900 * 0.40) / 1e6, AiRewrite::first()->cost(), 1e-9);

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

        $this->get('/admin/ai')->assertOk()->assertSee('AI descriptions')->assertSee('gemini-2.5-flash-lite');
        $this->post('/admin/ai/one', ['ref' => "https://learnician.com/cyprus/en/project/{$project->routeSlug()}"])->assertRedirect();
        $this->get('/admin/ai')->assertSee('Rewritten en text')->assertSee('ok');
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
        $this->get('/admin/ai')->assertSee('connected')->assertSee('1234')->assertDontSee('AIzaSECRET1234');

        // empty key field keeps the key; a custom model with its own prices
        $this->post('/admin/ai/settings', ['key' => '', 'model' => '_custom', 'custom_model' => 'gemini-9-ultra-lite', 'price_input' => 0.05, 'price_output' => 0.2, 'temperature' => 0.7, 'batch' => 50]);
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

        $this->post('/admin/ai/settings', ['remove_key' => 1, 'model' => 'gemini-2.5-flash-lite', 'temperature' => 0.7, 'batch' => 50]);
        $this->assertNull(\App\Models\Setting::find('ai.gemini.key'));
    }
}
